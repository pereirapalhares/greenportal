# -*- coding: utf-8 -*-
"""
Comparação de texto entre duas revisões para o visualizador do GreenPortal (entrega 6, 05/12/2026).
Chamado pela API do GED (principal/api/gestao_arquivos.php action=comparar), que confere sessão, permissão e unidade,
com o texto por página dos dois índices já preparados pelo serviço (texto.json; páginas escaneadas com o texto do OCR).

Uso: python visualizador_comparar.py <texto_a.json> <texto_b.json> <saida.json>

1) Alinha as páginas: páginas iguais nas duas revisões casam entre si; nos trechos diferentes, as páginas são pareadas em
   ordem e as que sobram contam como incluídas ou retiradas.
2) Nas páginas pareadas e diferentes, compara palavra a palavra.
Grava em <saida.json>: {"paginas_a", "paginas_b", "iguais", "mapa": [[pa, pb], ...], "diferencas": [
   {"pa", "pb", "tipo": "alterada|incluida|retirada", "trechos": [{"op": "-|+|~", "a": "...", "b": "..."}], "qtd"} ]}
(pa/pb = página no documento aberto (A) e no comparado (B); 0 quando a página não existe naquele lado).
"""
import difflib
import json
import os
import re
import sys
import time
import unicodedata

ESP = re.compile(r'\s+', re.UNICODE)
MAX_PALAVRAS = 6000      # por página (o resto da página fica de fora da comparação palavra a palavra)
MAX_TRECHOS = 60         # por página, na lista
MAX_TEXTO = 240          # caracteres de cada lado de um trecho


def dobrar(t):
    s = []
    for c in t:
        d = unicodedata.normalize('NFKD', c)
        b = d[0] if d else c
        l = b.lower()
        s.append(l[0] if l else b)
    return ''.join(s)


def corta(t):
    t = t.strip()
    return t if len(t) <= MAX_TEXTO else t[:MAX_TEXTO] + '…'


def comparar_pagina(ta, tb):
    pa, pb = ESP.split(ta.strip())[:MAX_PALAVRAS] if ta.strip() else [], ESP.split(tb.strip())[:MAX_PALAVRAS] if tb.strip() else []
    da, db = [dobrar(x) for x in pa], [dobrar(x) for x in pb]
    sm = difflib.SequenceMatcher(None, da, db, autojunk=False)
    trechos, qtd = [], 0
    for op, i1, i2, j1, j2 in sm.get_opcodes():
        if op == 'equal':
            continue
        qtd += 1
        if len(trechos) >= MAX_TRECHOS:
            continue
        a, b = ' '.join(pa[i1:i2]), ' '.join(pb[j1:j2])
        trechos.append({'op': '-' if op == 'delete' else ('+' if op == 'insert' else '~'), 'a': corta(a), 'b': corta(b)})
    return trechos, qtd


def main():
    if len(sys.argv) < 4:
        print(json.dumps({'ok': False, 'erro': 'uso: visualizador_comparar.py <texto_a.json> <texto_b.json> <saida.json>'}))
        return 1
    inicio = time.time()
    with open(sys.argv[1], 'r', encoding='utf-8') as f:
        ta = json.load(f)
    with open(sys.argv[2], 'r', encoding='utf-8') as f:
        tb = json.load(f)
    ta = [ESP.sub(' ', str(x or '')).strip() for x in ta]
    tb = [ESP.sub(' ', str(x or '')).strip() for x in tb]
    sa, sb = [dobrar(x) for x in ta], [dobrar(x) for x in tb]
    mapa, difs, iguais = [], [], 0
    sm = difflib.SequenceMatcher(None, sa, sb, autojunk=False)
    for op, i1, i2, j1, j2 in sm.get_opcodes():
        if op == 'equal':
            for k in range(i2 - i1):
                mapa.append([i1 + k + 1, j1 + k + 1])
                iguais += 1
            continue
        n = min(i2 - i1, j2 - j1)
        for k in range(n):
            a, b = i1 + k, j1 + k
            mapa.append([a + 1, b + 1])
            trechos, qtd = comparar_pagina(ta[a], tb[b])
            if qtd == 0:  # diferença só de espaços / maiúsculas
                iguais += 1
                continue
            difs.append({'pa': a + 1, 'pb': b + 1, 'tipo': 'alterada', 'qtd': qtd, 'trechos': trechos})
        for a in range(i1 + n, i2):
            mapa.append([a + 1, 0])
            difs.append({'pa': a + 1, 'pb': 0, 'tipo': 'retirada', 'qtd': 1, 'trechos': [{'op': '-', 'a': corta(ta[a]), 'b': ''}]})
        for b in range(j1 + n, j2):
            mapa.append([0, b + 1])
            difs.append({'pa': 0, 'pb': b + 1, 'tipo': 'incluida', 'qtd': 1, 'trechos': [{'op': '+', 'a': '', 'b': corta(tb[b])}]})
    saida = {'ok': True, 'paginas_a': len(ta), 'paginas_b': len(tb), 'iguais': iguais, 'mapa': mapa, 'diferencas': difs,
             'segundos': round(time.time() - inicio, 2)}
    tmp = sys.argv[3] + '.tmp'
    with open(tmp, 'w', encoding='utf-8') as f:
        json.dump(saida, f, ensure_ascii=False, separators=(',', ':'))
    os.replace(tmp, sys.argv[3])
    print(json.dumps({'ok': True, 'diferencas': len(difs), 'segundos': saida['segundos']}))
    return 0


if __name__ == '__main__':
    sys.exit(main())
