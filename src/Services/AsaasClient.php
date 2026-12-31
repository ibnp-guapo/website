<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AsaasApiException;
use App\Support\Env;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JsonException;

/**
 * Cliente HTTP servidor a servidor para a API v3 do Asaas (Spec 27, seção 5).
 *
 * Responsável pelas chamadas de cobrança PIX:
 * - POST /customers
 * - POST /payments (billingType: PIX)
 * - GET /payments/{id}/pixQrCode
 *
 * E pelas doações mensais da adoção missionária (Spec 29):
 * - POST /checkouts (cartão, digitado na página do Asaas)
 * - POST e GET /pix/automatic/authorizations
 * - POST /subscriptions e GET /subscriptions/{id}/payments
 */
final class AsaasClient
{
    public const NOME_PADRAO_DOADOR = 'Doador do Centro Educacional';
    public const USER_AGENT = 'IBNP-Guapo-Website/1.0';
    private const HOST_PRODUCAO = 'api.asaas.com';
    private const TIMEOUT_SEGUNDOS = 15;
    private const CONNECT_TIMEOUT_SEGUNDOS = 5;

    private string $apiKey;
    private string $apiUrl;
    private string $userAgent;

    /** @var (callable(string, string, list<string>, ?string): array{status: int, body: string})|null */
    private $transporte;

    /**
     * @param (callable(string, string, list<string>, ?string): array{status: int, body: string})|null $transporte
     */
    public function __construct(
        ?string $apiKey = null,
        ?string $apiUrl = null,
        ?callable $transporte = null,
        string $userAgent = self::USER_AGENT
    ) {
        $this->apiKey = trim($apiKey ?? (string) Env::get('ASAAS_API_KEY', ''));
        $this->apiUrl = rtrim(trim($apiUrl ?? (string) Env::get('ASAAS_API_URL', '')), '/');
        $this->transporte = $transporte;
        $this->userAgent = trim($userAgent) !== '' ? trim($userAgent) : self::USER_AGENT;
    }

    public function configurado(): bool
    {
        return $this->apiKey !== '' && $this->apiUrl !== '';
    }

    /**
     * Qualquer endereço que não seja o de produção é tratado como teste.
     */
    public function ambienteDeTeste(): bool
    {
        return parse_url($this->apiUrl, PHP_URL_HOST) !== self::HOST_PRODUCAO;
    }

    /**
     * Cria um cliente (customer) no Asaas. Se o nome estiver vazio, usa o nome padrão da campanha.
     */
    public function criarCustomer(string $email, string $cpfCnpj, ?string $nome = null): string
    {
        $nomeLimpo = trim((string) $nome);
        $digitos = preg_replace('/\D+/', '', $cpfCnpj) ?? '';

        $dados = $this->requisitar('POST', '/customers', [
            'name' => $nomeLimpo !== '' ? $nomeLimpo : self::NOME_PADRAO_DOADOR,
            'cpfCnpj' => $digitos,
            'email' => trim($email),
        ]);

        if (!isset($dados['id']) || !is_string($dados['id']) || trim($dados['id']) === '') {
            throw new AsaasApiException('Resposta inválida do Asaas ao criar cliente.');
        }

        return $dados['id'];
    }

    /**
     * Cria uma cobrança PIX com vencimento para o dia seguinte em America/Sao_Paulo.
     *
     * @return array{id: string, status: string, value: float, dueDate: string}
     */
    public function criarCobrancaPix(
        string $customerId,
        int $valorCentavos,
        string $descricao,
        string $referenciaExterna,
        ?DateTimeImmutable $agora = null
    ): array {
        if ($valorCentavos <= 0) {
            throw new InvalidArgumentException('O valor da cobrança deve ser maior que zero.');
        }

        $fuso = new DateTimeZone('America/Sao_Paulo');
        $base = $agora ? $agora->setTimezone($fuso) : new DateTimeImmutable('now', $fuso);
        $vencimento = $base->modify('+1 day')->format('Y-m-d');

        $dados = $this->requisitar('POST', '/payments', [
            'customer' => trim($customerId),
            'billingType' => 'PIX',
            'value' => round($valorCentavos / 100, 2),
            'dueDate' => $vencimento,
            'description' => trim($descricao),
            'externalReference' => trim($referenciaExterna),
        ]);

        if (!isset($dados['id']) || !is_string($dados['id']) || trim($dados['id']) === '') {
            throw new AsaasApiException('Resposta inválida do Asaas ao criar cobrança PIX.');
        }

        return [
            'id' => $dados['id'],
            'status' => isset($dados['status']) && is_string($dados['status']) ? $dados['status'] : 'PENDING',
            'value' => isset($dados['value']) && is_numeric($dados['value']) ? (float) $dados['value'] : round($valorCentavos / 100, 2),
            'dueDate' => isset($dados['dueDate']) && is_string($dados['dueDate']) ? $dados['dueDate'] : $vencimento,
        ];
    }

    /**
     * Obtém a imagem Base64, o código copia-e-cola e a validade do QR Code PIX.
     *
     * @return array{encodedImage: string, payload: string, expirationDate: string}
     */
    public function obterQrCodePix(string $paymentId): array
    {
        $idLimpo = trim($paymentId);
        if ($idLimpo === '') {
            throw new InvalidArgumentException('Identificador de cobrança inválido.');
        }

        $dados = $this->requisitar('GET', '/payments/' . rawurlencode($idLimpo) . '/pixQrCode');

        if (
            !isset($dados['encodedImage']) || !is_string($dados['encodedImage']) || $dados['encodedImage'] === '' ||
            !isset($dados['payload']) || !is_string($dados['payload']) || $dados['payload'] === ''
        ) {
            throw new AsaasApiException('Resposta inválida do Asaas ao obter o QR Code PIX.');
        }

        return [
            'encodedImage' => $dados['encodedImage'],
            'payload' => $dados['payload'],
            'expirationDate' => isset($dados['expirationDate']) && is_string($dados['expirationDate'])
                ? $dados['expirationDate']
                : '',
        ];
    }

    /**
     * Cria a página do Asaas em que a pessoa digita o cartão, cobrado todo mês a partir de $primeira.
     *
     * @return array{id: string, link: string}
     */
    public function criarCheckoutMensal(
        string $customerId,
        int $valorCentavos,
        string $descricao,
        string $referenciaExterna,
        DateTimeImmutable $primeira,
        string $urlSucesso,
        string $urlVolta
    ): array {
        $dados = $this->requisitar('POST', '/checkouts', [
            'customer' => $customerId,
            'billingTypes' => ['CREDIT_CARD'],
            'chargeTypes' => ['RECURRENT'],
            'minutesToExpire' => 60,
            'externalReference' => $referenciaExterna,
            'callback' => ['successUrl' => $urlSucesso, 'cancelUrl' => $urlVolta, 'expiredUrl' => $urlVolta],
            'items' => [[
                'name' => mb_substr($descricao, 0, 30),
                'description' => 'Doação mensal. Pode ser cancelada quando quiser.',
                'quantity' => 1,
                'value' => round($valorCentavos / 100, 2),
            ]],
            'subscription' => ['cycle' => 'MONTHLY', 'nextDueDate' => $primeira->format('Y-m-d')],
        ]);
        $id = self::idDaResposta($dados);
        $link = $dados['link'] ?? null;

        return [
            'id' => $id,
            'link' => is_string($link) && preg_match('#^https?://#', $link) === 1
                ? $link
                : 'https://asaas.com/checkoutSession/show?id=' . rawurlencode($id),
        ];
    }

    /**
     * Cria a autorização de Pix Automático: o QR Code paga o primeiro mês e autoriza os próximos.
     */
    public function criarAutorizacaoPix(
        string $customerId,
        int $valorCentavos,
        string $descricao,
        string $contrato,
        DateTimeImmutable $segundoMes
    ): string {
        $valor = round($valorCentavos / 100, 2);

        return self::idDaResposta($this->requisitar('POST', '/pix/automatic/authorizations', [
            'customerId' => $customerId,
            'contractId' => mb_substr($contrato, 0, 35),
            'description' => mb_substr($descricao, 0, 35),
            'frequency' => 'MONTHLY',
            'startDate' => $segundoMes->format('Y-m-d'),
            'value' => $valor,
            'paymentCreationMode' => 'SUBSCRIPTION',
            'retryPolicy' => 'ALLOW_THREE_IN_SEVEN_DAYS',
            'immediateQrCode' => ['expirationSeconds' => 86400, 'originalValue' => $valor, 'description' => mb_substr($descricao, 0, 35)],
        ]));
    }

    /**
     * @return array{status: string, qr_code: array{encodedImage: string, payload: string}|null}
     */
    public function obterAutorizacaoPix(string $autorizacaoId): array
    {
        $dados = $this->requisitar('GET', '/pix/automatic/authorizations/' . rawurlencode($autorizacaoId));
        $imagem = $dados['encodedImage'] ?? null;
        $codigo = $dados['payload'] ?? null;

        return [
            'status' => is_string($dados['status'] ?? null) ? $dados['status'] : '',
            'qr_code' => is_string($imagem) && $imagem !== '' && is_string($codigo) && $codigo !== ''
                ? ['encodedImage' => $imagem, 'payload' => $codigo]
                : null,
        ];
    }

    /**
     * Cria a cobrança mensal que o Asaas envia por e-mail, para pagar com PIX ou boleto.
     */
    public function criarAssinatura(
        string $customerId,
        int $valorCentavos,
        string $descricao,
        string $referenciaExterna,
        DateTimeImmutable $primeira
    ): string {
        return self::idDaResposta($this->requisitar('POST', '/subscriptions', [
            'customer' => $customerId,
            'billingType' => 'UNDEFINED',
            'value' => round($valorCentavos / 100, 2),
            'nextDueDate' => $primeira->format('Y-m-d'),
            'cycle' => 'MONTHLY',
            'description' => $descricao,
            'externalReference' => $referenciaExterna,
        ]));
    }

    /**
     * Endereço da primeira cobrança da assinatura. O Asaas pode já ter criado a do mês seguinte.
     */
    public function linkDaPrimeiraCobranca(string $assinaturaId): ?string
    {
        $cobrancas = $this->requisitar('GET', '/subscriptions/' . rawurlencode($assinaturaId) . '/payments')['data'] ?? [];
        $cobrancas = is_array($cobrancas) ? array_filter($cobrancas, is_array(...)) : [];
        usort($cobrancas, static fn (array $a, array $b): int => ($a['dueDate'] ?? '') <=> ($b['dueDate'] ?? ''));
        $link = $cobrancas[0]['invoiceUrl'] ?? null;

        return is_string($link) && preg_match('#^https?://#', $link) === 1 ? $link : null;
    }

    /**
     * @param array<string, mixed> $dados
     */
    private static function idDaResposta(array $dados): string
    {
        if (!is_string($dados['id'] ?? null) || trim($dados['id']) === '') {
            throw new AsaasApiException('Resposta do Asaas sem identificador.');
        }

        return $dados['id'];
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function requisitar(string $metodo, string $caminho, ?array $payload = null): array
    {
        if ($this->apiKey === '' || $this->apiUrl === '') {
            throw new AsaasApiException('Integração com a API Asaas não configurada.');
        }

        if (!str_starts_with($this->apiUrl, 'https://') && !str_starts_with($this->apiUrl, 'http://')) {
            throw new AsaasApiException('URL da API Asaas inválida.');
        }

        $url = $this->apiUrl . $caminho;
        $headers = [
            'Accept: application/json',
            'User-Agent: ' . $this->userAgent,
            'access_token: ' . $this->apiKey,
        ];

        $corpo = null;
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            try {
                $corpo = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new AsaasApiException('Não foi possível preparar a requisição para o Asaas.', null, $e);
            }
        }

        $resposta = $this->executarTransporte($metodo, $url, $headers, $corpo);
        $status = $resposta['status'];

        if ($status < 200 || $status >= 300) {
            throw new AsaasApiException(
                sprintf('A API do Asaas retornou erro HTTP %d.', $status),
                $status
            );
        }

        try {
            $decodificado = json_decode($resposta['body'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new AsaasApiException('Resposta inválida recebida da API Asaas.', $status, $e);
        }

        if (!is_array($decodificado)) {
            throw new AsaasApiException('Formato inesperado na resposta da API Asaas.', $status);
        }

        return $decodificado;
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    private function executarTransporte(string $metodo, string $url, array $headers, ?string $corpo): array
    {
        if ($this->transporte !== null) {
            return ($this->transporte)($metodo, $url, $headers, $corpo);
        }

        if (!function_exists('curl_init')) {
            throw new AsaasApiException('Extensão cURL indisponível no servidor.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new AsaasApiException('Não foi possível iniciar a comunicação com o Asaas.');
        }

        try {
            $opcoes = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $metodo,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SEGUNDOS,
                CURLOPT_TIMEOUT => self::TIMEOUT_SEGUNDOS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ];

            if ($corpo !== null) {
                $opcoes[CURLOPT_POSTFIELDS] = $corpo;
            }

            curl_setopt_array($ch, $opcoes);
            $resultado = curl_exec($ch);
            if ($resultado === false) {
                throw new AsaasApiException('Falha de rede ao comunicar com a API Asaas.');
            }

            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

            return [
                'status' => $status,
                'body' => (string) $resultado,
            ];
        } finally {
            curl_close($ch);
        }
    }
}
