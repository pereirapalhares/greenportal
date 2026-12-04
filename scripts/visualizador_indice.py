# -*- coding: utf-8 -*-
"""
Preparo de PDF para o visualizador do GreenPortal (migração 438, entrega 1 — documentos grandes).
Chamado SÓ pelo serviço scripts/visualizador-preparo-worker.php (orquestrador, Agendador do Windows).

Uso: python visualizador_indice.py <arquivo.pdf> <pasta_saida> [--sem-miniaturas] [--largura-miniatura=180]

Grava em <pasta_saida>:
  meta.json      páginas, tamanho de cada página (pontos), páginas sem texto, miniaturas (sim/não), tempo
  texto.json     lista com o texto de cada página (espaços repetidos reduzidos a um)
  busca.json     o mesmo texto "dobrado" para busca: minúsculo e sem acento, com O MESMO número de caracteres
                 (a posição encontrada em busca.json vale para texto.json — usada no trecho do resultado)
  mini/p0001.jpg miniaturas das páginas (quando o Pillow estiver instalado)
  progresso.json andamento (páginas feitas), atualizado durante o preparo
Saída padrão: uma linha JSON com o resumo. Código de saída 0 = ok; 2 = biblioteca faltando; 3 = PDF com senha; 1 = outro erro.

Biblioteca: pypdfium2 (licença Apache-2.0/BSD-3, uso comercial permitido). Instalação no servidor:
  E:\\Python37\\python.exe -m pip install pypdfium2
"""
import json
import os
import re
import sys
import time
import unicodedata

ESPACOS = re.compile(r'\s+', re.UNICODE)


def dobrar(texto):
    """Minúsculo e sem acento, caractere por caractere (mantém o tamanho). O PHP faz o mesmo no termo buscado."""
    saida = []
    for c in texto:
        d = unicodedata.normalize('NFKD', c)
        b = d[0] if d else c
        l = b.lower()
        saida.append(l[0] if l else b)
    return ''.join(saida)


def gravar(caminho, dados):
    tmp = caminho + '.tmp'
    with open(tmp, 'w', encoding='utf-8') as f:
        json.dump(dados, f, ensure_ascii=False, separators=(',', ':'))
    os.replace(tmp, caminho)


def main():
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    opcoes = [a for a in sys.argv[1:] if a.startswith('--')]
    if len(args) < 2:
        print(json.dumps({'ok': False, 'erro': 'uso: visualizador_indice.py <pdf> <pasta>'}))
        return 1
    origem, pasta = args[0], args[1]
    sem_mini = '--sem-miniaturas' in opcoes
    largura_mini = 180
    for o in opcoes:
        if o.startswith('--largura-miniatura='):
            largura_mini = max(80, min(400, int(o.split('=', 1)[1])))
    try:
        import pypdfium2 as pdfium
    except Exception as e:  # noqa
        print(json.dumps({'ok': False, 'erro': 'Biblioteca pypdfium2 não instalada no Python do servidor (python -m pip install pypdfium2): %s' % e}))
        return 2
    pil = False
    if not sem_mini:
        try:
            import PIL  # noqa
            pil = True
        except Exception:
            pil = False

    inicio = time.time()
    os.makedirs(pasta, exist_ok=True)
    try:
        doc = pdfium.PdfDocument(origem)
    except Exception as e:  # noqa
        msg = str(e)
        if 'password' in msg.lower() or 'senha' in msg.lower():
            print(json.dumps({'ok': False, 'erro': 'PDF protegido por senha: não é possível preparar a busca nem as miniaturas.'}))
            return 3
        print(json.dumps({'ok': False, 'erro': 'Não foi possível abrir o PDF: %s' % msg}))
        return 1

    total = len(doc)
    textos, buscas, tamanhos = [], [], []
    sem_texto = 0
    if pil:
        os.makedirs(os.path.join(pasta, 'mini'), exist_ok=True)
    for i in range(total):
        pagina = doc[i]
        try:
            largura, altura = pagina.get_size()
            tamanhos.append([round(float(largura), 2), round(float(altura), 2)])
            texto = ''
            try:
                tp = pagina.get_textpage()
                texto = tp.get_text_range() or ''
                tp.close()
            except Exception:
                texto = ''
            texto = ESPACOS.sub(' ', texto.replace('\x00', ' ')).strip()
            if not texto:
                sem_texto += 1
            textos.append(texto)
            buscas.append(dobrar(texto))
            if pil:
                try:
                    escala = float(largura_mini) / max(1.0, float(largura))
                    bmp = pagina.render(scale=escala)
                    img = bmp.to_pil()
                    if img.mode not in ('RGB', 'L'):
                        img = img.convert('RGB')
                    img.save(os.path.join(pasta, 'mini', 'p%04d.jpg' % (i + 1)), 'JPEG', quality=70, optimize=True)
                    bmp.close()
                except Exception:
                    pass
        finally:
            pagina.close()
        if (i + 1) % 25 == 0 or i + 1 == total:
            gravar(os.path.join(pasta, 'progresso.json'), {'feitas': i + 1, 'total': total})
    doc.close()

    gravar(os.path.join(pasta, 'texto.json'), textos)
    gravar(os.path.join(pasta, 'busca.json'), buscas)
    meta = {
        'versao': 'p1', 'paginas': total, 'tamanhos': tamanhos, 'sem_texto': sem_texto,
        'miniaturas': pil, 'largura_miniatura': largura_mini if pil else 0,
        'bytes_origem': os.path.getsize(origem), 'segundos': round(time.time() - inicio, 1),
        'gerado_em': time.strftime('%Y-%m-%d %H:%M:%S'),
    }
    gravar(os.path.join(pasta, 'meta.json'), meta)
    print(json.dumps({'ok': True, 'paginas': total, 'sem_texto': sem_texto, 'miniaturas': pil, 'segundos': meta['segundos']}))
    return 0


if __name__ == '__main__':
    sys.exit(main())
