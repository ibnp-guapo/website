import copy
import json
from datetime import date

import jsonschema

def validar(campanha, validator):
    """Erros de estrutura (schema) e de datas (que o JSON Schema nao expressa)."""
    erros = [f'{".".join(str(p) for p in e.path)}: {e.message}' for e in validator.iter_errors(campanha)]
    if erros:
        return erros

    datas = [o['data'] for o in campanha['ofertasForaDoSite']]
    for texto in [campanha['prazo'], campanha.get('destaqueDesde', campanha['prazo']), *datas]:
        try:
            date.fromisoformat(texto)
        except ValueError:
            erros.append(f'data invalida: {texto}')
    if not campanha['prazo'].startswith(f'{campanha["ano"]}-'):
        erros.append('prazo: deve ser no ano da campanha')
    if datas != sorted(datas):
        erros.append('ofertasForaDoSite: devem estar da mais antiga para a mais nova')
    return erros


# O validador tambem precisa recusar dados errados
def meta_em_reais(c):
    c['metaCentavos'] = 1800


def prazo_de_outro_ano(c):
    c['prazo'] = f'{c["ano"] + 1}-05-09'


def prazo_impossivel(c):
    c['prazo'] = f'{c["ano"]}-02-30'


def oferta_com_nome(c):
    c['ofertasForaDoSite'].append({'data': f'{c["ano"]}-12-31', 'centavos': 5000, 'nome': 'Fulano'})


def ofertas_fora_de_ordem(c):
    c['ofertasForaDoSite'] = [{'data': '2027-03-07', 'centavos': 5000}, {'data': '2027-02-07', 'centavos': 5000}]


ALTERACOES = (meta_em_reais, prazo_de_outro_ano, prazo_impossivel, oferta_com_nome, ofertas_fora_de_ordem)

for tipo in ('estaduais', 'mundiais'):
    base = f'data/missoes-{tipo}/campanha'
    with open(f'{base}.schema.json', 'r', encoding='utf-8') as f:
        schema = json.load(f)
    with open(f'{base}.json', 'r', encoding='utf-8') as f:
        data = json.load(f)
    jsonschema.Draft202012Validator.check_schema(schema)
    validator = jsonschema.Draft202012Validator(schema)

    erros = validar(data, validator)
    if erros:
        print(f'ERROS ENCONTRADOS EM {tipo} ({len(erros)}):')
        for erro in erros:
            print(f'  - {erro}')
        exit(1)

    for alterar in ALTERACOES:
        copia = copy.deepcopy(data)
        alterar(copia)
        if not validar(copia, validator):
            print(f'ERRO: o validador aceitou um dado invalido em {tipo} ({alterar.__name__}).')
            exit(1)

    print(f'Validacao da campanha de Missoes {tipo.capitalize()}: 100% SUCCESS!')
