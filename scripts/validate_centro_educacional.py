import copy
import json
from decimal import Decimal, ROUND_HALF_UP

import jsonschema

BASE = 'data/centro-educacional/campanha'

with open(f'{BASE}.schema.json', 'r', encoding='utf-8') as f:
    schema = json.load(f)

with open(f'{BASE}.json', 'r', encoding='utf-8') as f:
    data = json.load(f, parse_float=Decimal)

jsonschema.Draft202012Validator.check_schema(schema)
validator = jsonschema.Draft202012Validator(schema)


def validar(campanha):
    """Erros de estrutura (schema) e de contas (que o JSON Schema nao expressa)."""
    erros = [f'{".".join(str(p) for p in e.path)}: {e.message}' for e in validator.iter_errors(campanha)]
    if erros:
        return erros

    precos = {m['id']: m['precoCentavos'] for m in campanha['materiais']}
    for ambiente in campanha['ambientes']:
        for item in ambiente['itens']:
            valor = Decimal(str(item['quantidade'])) * precos[item['material']]
            esperado = int(valor.quantize(Decimal(1), ROUND_HALF_UP))
            if item['metaCentavos'] != esperado:
                erros.append(f'{ambiente["id"]}/{item["material"]}: meta {item["metaCentavos"]}, esperado {esperado}')
        if ambiente['metaCentavos'] != sum(i['metaCentavos'] for i in ambiente['itens']):
            erros.append(f'{ambiente["id"]}: meta diferente da soma dos itens')
    if campanha['metaCentavos'] != sum(a['metaCentavos'] for a in campanha['ambientes']):
        erros.append('meta total diferente da soma dos ambientes')
    return erros


erros = validar(data)
if erros:
    print(f'ERROS ENCONTRADOS ({len(erros)}):')
    for erro in erros:
        print(f'  - {erro}')
    exit(1)


# O validador tambem precisa recusar dados errados (Spec 27, secao 10)
def fora_de_ordem(c):
    c['ambientes'][0], c['ambientes'][1] = c['ambientes'][1], c['ambientes'][0]


def material_desconhecido(c):
    c['ambientes'][1]['itens'][0]['material'] = 'gesso'


def total_inconsistente(c):
    c['metaCentavos'] += 1


def celula_inconsistente(c):
    c['ambientes'][1]['itens'][0]['metaCentavos'] += 1


def hall_com_porta(c):
    c['ambientes'][0]['itens'].append(copy.deepcopy(c['ambientes'][1]['itens'][5]))


for alterar in (fora_de_ordem, material_desconhecido, total_inconsistente, celula_inconsistente, hall_com_porta):
    copia = copy.deepcopy(data)
    alterar(copia)
    if not validar(copia):
        print(f'ERRO: o validador aceitou um dado invalido ({alterar.__name__}).')
        exit(1)

print('Validacao da campanha do Centro Educacional: 100% SUCCESS!')
print(f'Ambientes: {len(data["ambientes"])} | Materiais: {len(data["materiais"])} | Meta: {data["metaCentavos"]} centavos')
