import copy
import json
from datetime import date

import jsonschema

BASE = 'data/cestas-basicas/campanha'

with open(f'{BASE}.schema.json', 'r', encoding='utf-8') as f:
    schema = json.load(f)

with open(f'{BASE}.json', 'r', encoding='utf-8') as f:
    data = json.load(f)

jsonschema.Draft202012Validator.check_schema(schema)
validator = jsonschema.Draft202012Validator(schema)


def validar(campanha):
    """Erros de estrutura (schema) e de ordem e datas (que o JSON Schema nao expressa)."""
    erros = [f'{".".join(str(p) for p in e.path)}: {e.message}' for e in validator.iter_errors(campanha)]
    if erros:
        return erros

    inicios = [r['aPartirDaRodada'] for r in campanha['rodadas']]
    if inicios[0] != 1 or inicios != sorted(set(inicios)):
        erros.append('rodadas: devem comecar na 1 e estar em ordem, sem repetir')

    datas = [e['data'] for e in campanha['entregas']]
    for texto in datas:
        try:
            date.fromisoformat(texto)
        except ValueError:
            erros.append(f'entregas: data invalida {texto}')
    if datas != sorted(datas):
        erros.append('entregas: devem estar da mais antiga para a mais nova')
    return erros


erros = validar(data)
if erros:
    print(f'ERROS ENCONTRADOS ({len(erros)}):')
    for erro in erros:
        print(f'  - {erro}')
    exit(1)


# O validador tambem precisa recusar dados errados
def sem_primeira_rodada(c):
    c['rodadas'][0]['aPartirDaRodada'] = 2


def rodada_repetida(c):
    c['rodadas'].append(copy.deepcopy(c['rodadas'][0]))


def preco_em_reais(c):
    c['rodadas'][0]['precoCentavos'] = 65


def data_impossivel(c):
    c['entregas'].append({'data': '9999-02-30', 'cestas': 10})


for alterar in (sem_primeira_rodada, rodada_repetida, preco_em_reais, data_impossivel):
    copia = copy.deepcopy(data)
    alterar(copia)
    if not validar(copia):
        print(f'ERRO: o validador aceitou um dado invalido ({alterar.__name__}).')
        exit(1)

print('Validacao da campanha de cestas basicas: 100% SUCCESS!')
