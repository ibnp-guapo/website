import copy
import json

import jsonschema

BASE = 'data/adocao-missionaria/campanha'

with open(f'{BASE}.schema.json', 'r', encoding='utf-8') as f:
    schema = json.load(f)

with open(f'{BASE}.json', 'r', encoding='utf-8') as f:
    data = json.load(f)

jsonschema.Draft202012Validator.check_schema(schema)
validator = jsonschema.Draft202012Validator(schema)


def validar(campanha):
    return [f'{".".join(str(p) for p in e.path)}: {e.message}' for e in validator.iter_errors(campanha)]


erros = validar(data)
if erros:
    print(f'ERROS ENCONTRADOS ({len(erros)}):')
    for erro in erros:
        print(f'  - {erro}')
    exit(1)

# O validador tambem precisa recusar dados errados
for campo, valor in (
    ('parcelaCentavos', 6000),
    ('metaPercentual', 0),
    ('pixAutomatico', 'sim'),
    ('igrejas', [{'nome': 'Igreja sem cidade'}]),
    ('pessoas', ['Nome de pessoa']),
):
    copia = copy.deepcopy(data)
    copia[campo] = valor
    if not validar(copia):
        print(f'ERRO: o validador aceitou um dado invalido ({campo}).')
        exit(1)

print('Validacao da adocao missionaria: 100% SUCCESS!')
