# -*- coding: utf-8 -*-
"""
OCR das páginas escaneadas para o visualizador do GreenPortal (entrega 6, 05/12/2026).
Chamado SÓ pelo serviço scripts/visualizador-preparo-worker.php (orquestrador, Agendador do Windows), depois do preparo
normal (visualizador_indice.py): lê com o Tesseract as páginas que ficaram sem texto e completa o índice, aos poucos
(cada chamada trabalha até --limite segundos e para; a próxima continua de onde parou).

Uso: python visualizador_ocr.py <arquivo.pdf> <pasta_do_indice> --tesseract=<tesseract.exe> [--limite=45] [--dpi=200]
                                [--idioma=por+eng] [--teste-paginas=1,2]

Grava na pasta do índice:
  ocr/p0001.json   palavras da página com a posição em frações da página como ela aparece (com a rotação do PDF):
                   {"w": [[x, y, largura, altura, "palavra"], ...]}
  texto.json / busca.json   o texto lido entra no lugar da página vazia (a busca do servidor passa a encontrá-lo)
  meta.json        "ocr": {"total": páginas a ler, "feitas": lidas, "paginas": [páginas com texto lido], "concluido": bool}
                   "sem_texto": páginas que continuam sem texto
  ocr.pendente     some quando todas as páginas foram lidas
Saída padrão: uma linha JSON com o resumo. Código 0 = ok; 2 = biblioteca/programa faltando; 1 = outro erro.
"""
import json
import os
import re
import subprocess
import sys
import time
import unicodedata

ESPACOS = re.compile(r'\s+', re.UNICODE)


def dobrar(texto):
    saida = []
    for c in texto:
        d = unicodedata.normalize('NFKD', c)
        b = d[0] if d else c
        l = b.lower()
        saida.append(l[0] if l else b)
    return ''.join(saida)


def ler(caminho, padrao):
    try:
        with open(caminho, 'r', encoding='utf-8') as f:
            return json.load(f)
    except Exception:
        return padrao


def gravar(caminho, dados):
    tmp = caminho + '.tmp'
    with open(tmp, 'w', encoding='utf-8') as f:
        json.dump(dados, f, ensure_ascii=False, separators=(',', ':'))
    os.replace(tmp, caminho)


def opcao(opcoes, nome, padrao):
    for o in opcoes:
        if o.startswith('--' + nome + '='):
            return o.split('=', 1)[1].strip('"\'')
    return padrao


def tesseract_tsv(exe, imagem, base, idioma, segundos):
    """Roda o Tesseract (saída TSV com a posição de cada palavra). Devolve as linhas do TSV."""
    cmd = [exe, imagem, base, '-l', idioma, '--psm', '3', 'tsv']
    env = dict(os.environ)
    pasta_exe = os.path.dirname(exe)
    if pasta_exe and os.path.isdir(os.path.join(pasta_exe, 'tessdata')) and 'TESSDATA_PREFIX' not in env:
        env['TESSDATA_PREFIX'] = os.path.join(pasta_exe, 'tessdata')
    criar = 0x08000000 if os.name == 'nt' else 0  # CREATE_NO_WINDOW
    p = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=segundos, env=env, creationflags=criar)
    arq = base + '.tsv'
    if p.returncode != 0 or not os.path.isfile(arq):
        raise RuntimeError('Tesseract falhou (codigo %s): %s' % (p.returncode, p.stderr.decode('utf-8', 'replace')[-400:]))
    with open(arq, 'r', encoding='utf-8', errors='replace') as f:
        linhas = f.read().splitlines()
    os.remove(arq)
    return linhas


def palavras_do_tsv(linhas, larg, alt):
    """Palavras (nível 5) com posição em frações da imagem e o texto da página, linha a linha."""
    palavras, texto_linhas, chave_ant, atual = [], [], None, []
    for ln in linhas[1:]:
        c = ln.split('\t')
        if len(c) < 12 or c[0] != '5':
            continue
        t = c[11].strip()
        try:
            conf = float(c[10])
        except ValueError:
            conf = -1
        if not t or conf < 0:
            continue
        x, y, w, h = int(c[6]), int(c[7]), int(c[8]), int(c[9])
        palavras.append([round(x / float(larg), 5), round(y / float(alt), 5), round(w / float(larg), 5), round(h / float(alt), 5), t])
        chave = (c[2], c[3], c[4])  # bloco, parágrafo, linha
        if chave != chave_ant and atual:
            texto_linhas.append(' '.join(atual))
            atual = []
        chave_ant = chave
        atual.append(t)
    if atual:
        texto_linhas.append(' '.join(atual))
    return palavras, ESPACOS.sub(' ', ' '.join(texto_linhas)).strip()


def main():
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    opcoes = [a for a in sys.argv[1:] if a.startswith('--')]
    if len(args) < 2:
        print(json.dumps({'ok': False, 'erro': 'uso: visualizador_ocr.py <pdf> <pasta_indice> --tesseract=<exe>'}))
        return 1
    origem, pasta = args[0], args[1]
    exe = opcao(opcoes, 'tesseract', '')
    limite = max(5.0, float(opcao(opcoes, 'limite', '45')))
    dpi = max(100, min(400, int(opcao(opcoes, 'dpi', '200'))))
    idioma = opcao(opcoes, 'idioma', 'por+eng')
    teste = [int(x) for x in opcao(opcoes, 'teste-paginas', '').split(',') if x.strip().isdigit()]
    inicio = time.time()
    if not exe or not os.path.isfile(exe):
        print(json.dumps({'ok': False, 'erro': 'Tesseract nao encontrado (GREEN_TESSERACT ou tools\\OCR\\tesseract.exe).'}))
        return 2
    try:
        import pypdfium2 as pdfium
    except Exception as e:  # noqa
        print(json.dumps({'ok': False, 'erro': 'pypdfium2 nao instalado: %s' % e}))
        return 2

    meta_arq = os.path.join(pasta, 'meta.json')
    meta = ler(meta_arq, None)
    textos = ler(os.path.join(pasta, 'texto.json'), None)
    buscas = ler(os.path.join(pasta, 'busca.json'), None)
    if not isinstance(meta, dict) or not isinstance(textos, list) or not isinstance(buscas, list):
        print(json.dumps({'ok': False, 'erro': 'Indice do documento incompleto.'}))
        return 1
    pasta_ocr = os.path.join(pasta, 'ocr')
    os.makedirs(pasta_ocr, exist_ok=True)
    ocr = meta.get('ocr') if isinstance(meta.get('ocr'), dict) else {}
    # páginas a ler: as que o preparo deixou sem texto (guardadas na 1ª vez, porque o texto delas muda depois do OCR)
    if 'lista' not in ocr:
        ocr['lista'] = [i + 1 for i, t in enumerate(textos) if not str(t or '').strip()]
        ocr['total'] = len(ocr['lista'])
        ocr['paginas'] = []
        ocr['feitas'] = 0
        meta['sem_texto_original'] = int(meta.get('sem_texto', len(ocr['lista'])))
    lista = teste or ocr['lista']
    feitas = set(ocr.get('feitas_lista', []))
    com_texto = set(ocr.get('paginas', []))
    lidas_agora, erro = 0, None
    doc = None
    try:
        doc = pdfium.PdfDocument(origem)
        for p in lista:
            if p in feitas and not teste:
                continue
            if time.time() - inicio > limite:
                break
            if p < 1 or p > len(doc):
                feitas.add(p)
                continue
            pagina = doc[p - 1]
            try:
                bmp = pagina.render(scale=dpi / 72.0, grayscale=True)
                img = bmp.to_pil()
                larg, alt = img.size
                arq_img = os.path.join(pasta_ocr, '_pagina.png')
                img.save(arq_img, 'PNG')
                bmp.close()
            finally:
                pagina.close()
            restante = max(30, int(limite - (time.time() - inicio)) + 60)
            linhas = tesseract_tsv(exe, arq_img, os.path.join(pasta_ocr, '_saida'), idioma, restante)
            try:
                os.remove(arq_img)
            except OSError:
                pass
            palavras, texto = palavras_do_tsv(linhas, larg, alt)
            gravar(os.path.join(pasta_ocr, 'p%04d.json' % p), {'w': palavras})
            if texto:
                textos[p - 1] = texto
                buscas[p - 1] = dobrar(texto)
                com_texto.add(p)
            feitas.add(p)
            lidas_agora += 1
            if lidas_agora % 10 == 0:
                gravar(os.path.join(pasta, 'texto.json'), textos)
                gravar(os.path.join(pasta, 'busca.json'), buscas)
    except subprocess.TimeoutExpired:
        erro = 'Tesseract excedeu o tempo maximo.'
    except Exception as e:  # noqa
        erro = str(e)[:400]
    finally:
        if doc is not None:
            doc.close()
    if lidas_agora:
        gravar(os.path.join(pasta, 'texto.json'), textos)
        gravar(os.path.join(pasta, 'busca.json'), buscas)
    if not teste:
        ocr['feitas_lista'] = sorted(feitas)
        ocr['feitas'] = len([p for p in ocr['lista'] if p in feitas])
        ocr['paginas'] = sorted(com_texto)
        ocr['concluido'] = ocr['feitas'] >= ocr['total']
        ocr['dpi'] = dpi
        ocr['idioma'] = idioma
        ocr['atualizado_em'] = time.strftime('%Y-%m-%d %H:%M:%S')
        if erro:
            ocr['erros'] = int(ocr.get('erros', 0)) + 1
            ocr['erro'] = erro
            if ocr['erros'] >= 3:   # não insiste para sempre num PDF problemático
                ocr['concluido'] = True
        meta['ocr'] = ocr
        meta['sem_texto'] = len([1 for t in textos if not str(t or '').strip()])
        gravar(meta_arq, meta)
        if ocr['concluido']:
            try:
                os.remove(os.path.join(pasta, 'ocr.pendente'))
            except OSError:
                pass
    print(json.dumps({'ok': erro is None, 'erro': erro, 'lidas': lidas_agora, 'feitas': len(feitas), 'total': ocr.get('total', len(lista)),
                      'concluido': bool(ocr.get('concluido')), 'com_texto': len(com_texto), 'segundos': round(time.time() - inicio, 1)}))
    return 0 if erro is None else 1


if __name__ == '__main__':
    sys.exit(main())
