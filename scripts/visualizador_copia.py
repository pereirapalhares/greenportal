# -*- coding: utf-8 -*-
"""
GreenPortal - visualizador unico, entrega 4 (migracao 441): copia controlada de um PDF.

Uso: python visualizador_copia.py <entrada.pdf> <saida.pdf> <spec.json>

Desenha por cima de cada pagina, em vetor (o texto do documento continua selecionavel):
  - marcas d'agua (texto, cor, opacidade, tamanho, rotacao; CENTRO | MOSAICO | CABECALHO | RODAPE);
  - carimbos aplicados (conteudo congelado no servidor) e, se pedido, as marcacoes dos comentarios com o numero;
  - rodape de controle (quem gerou, quando, codigo da copia) e o QR de verificacao (segno, opcional);
  - no fim, se pedido, paginas com o resumo dos comentarios (ou, na assinatura interna da migracao 444, o manifesto de
    assinaturas: linhas sem pagina e com o texto de apresentacao em "intro").
As geometrias vem normalizadas 0..1 na pagina "como exibida" (com o /Rotate da propria pagina, sem o giro da tela),
como o PDF.js mostra; aqui sao levadas para o espaco do usuario do PDF de cada pagina.
Saida (stdout): JSON {ok, paginas, segundos}. Requer pypdfium2 (desenho), pypdf (junta as folhas sem reescrever as
paginas: rapido em PDF de 1000 paginas) e segno (QR).
Compativel com Python 3.7.
"""
import ctypes
import json
import math
import sys
import time

import pypdfium2 as pdfium
import pypdfium2.raw as c

try:
    import segno  # QR de verificacao
except Exception:  # pragma: no cover
    segno = None

FONTE = b"Helvetica"
FONTE_N = b"Helvetica-Bold"


def cor_hex(h, alfa=1.0):
    h = (h or "#000000").lstrip("#")
    if len(h) == 3:
        h = "".join(x * 2 for x in h)
    try:
        r, g, b = int(h[0:2], 16), int(h[2:4], 16), int(h[4:6], 16)
    except ValueError:
        r, g, b = 0, 0, 0
    return r, g, b, max(0, min(255, int(round(alfa * 255))))


def mul(m1, m2):
    """Composicao de afins [a b c d e f] (x' = a x + c y + e; y' = b x + d y + f): aplica m2 e depois m1."""
    a1, b1, c1, d1, e1, f1 = m1
    a2, b2, c2, d2, e2, f2 = m2
    return (a1 * a2 + c1 * b2, b1 * a2 + d1 * b2, a1 * c2 + c1 * d2, b1 * c2 + d1 * d2,
            a1 * e2 + c1 * f2 + e1, b1 * e2 + d1 * f2 + f1)


def aplica(m, x, y):
    return m[0] * x + m[2] * y + m[4], m[1] * x + m[3] * y + m[5]


class Pagina(object):
    """Liga a pagina 'como exibida' (pontos, y para baixo) ao espaco do usuario do PDF."""

    def __init__(self, doc, idx, geo=None):
        """geo = (rot, largura, altura) da pagina de destino: a pagina idx e uma folha de sobreposicao do mesmo tamanho,
        com origem em 0,0 (sem /Rotate); sem geo, desenha direto na pagina idx (paginas do resumo)."""
        self.doc = doc
        self.page = doc[idx]
        self.raw = self.page.raw
        if geo:
            rot, wu, hu = geo[0] % 360, float(geo[1]), float(geo[2])
            x0 = y0 = 0.0
        else:
            rot = int(self.page.get_rotation() or 0) % 360
            try:
                x0, y0, x1, y1 = self.page.get_cropbox()
            except Exception:
                x0, y0, x1, y1 = self.page.get_mediabox()
            wu, hu = x1 - x0, y1 - y0
        self.W, self.H = (hu, wu) if rot in (90, 270) else (wu, hu)
        self.M = {0: (1, 0, 0, -1, x0, y0 + hu), 90: (0, 1, 1, 0, x0, y0),
                  180: (-1, 0, 0, 1, x0 + wu, y0), 270: (0, -1, -1, 0, x0 + wu, y0 + hu)}[rot]
        self.mudou = False

    def pt(self, u, v):
        """Ponto normalizado 0..1 da pagina exibida -> espaco do usuario."""
        return aplica(self.M, u * self.W, v * self.H)

    def ptd(self, px, py):
        return aplica(self.M, px, py)

    # ------------------------------------------------------------------ desenho
    def _estilo(self, obj, traco, preench, largura):
        if traco:
            c.FPDFPageObj_SetStrokeColor(obj, *traco)
            c.FPDFPageObj_SetStrokeWidth(obj, ctypes.c_float(largura))
        if preench:
            c.FPDFPageObj_SetFillColor(obj, *preench)
        c.FPDFPath_SetDrawMode(obj, c.FPDF_FILLMODE_WINDING if preench else c.FPDF_FILLMODE_NONE, bool(traco))
        try:
            c.FPDFPageObj_SetLineJoin(obj, c.FPDF_LINEJOIN_ROUND)
            c.FPDFPageObj_SetLineCap(obj, c.FPDF_LINECAP_ROUND)
        except Exception:
            pass
        c.FPDFPage_InsertObject(self.raw, obj)
        self.mudou = True

    def caminho(self, subcaminhos, traco=None, preench=None, largura=1.0):
        """subcaminhos: lista de (pontos_display, fechado, curvas) — curvas: lista de segmentos bezier opcionais."""
        obj = None
        for sp in subcaminhos:
            pts, fechado = sp[0], sp[1]
            if not pts:
                continue
            x, y = self.ptd(*pts[0])
            if obj is None:
                obj = c.FPDFPageObj_CreateNewPath(ctypes.c_float(x), ctypes.c_float(y))
            else:
                c.FPDFPath_MoveTo(obj, ctypes.c_float(x), ctypes.c_float(y))
            for p in pts[1:]:
                if len(p) == 6:  # bezier: c1x c1y c2x c2y x y
                    a = self.ptd(p[0], p[1]); b = self.ptd(p[2], p[3]); d = self.ptd(p[4], p[5])
                    c.FPDFPath_BezierTo(obj, *[ctypes.c_float(v) for v in (a[0], a[1], b[0], b[1], d[0], d[1])])
                else:
                    x, y = self.ptd(*p)
                    c.FPDFPath_LineTo(obj, ctypes.c_float(x), ctypes.c_float(y))
            if fechado:
                c.FPDFPath_Close(obj)
        if obj is not None:
            self._estilo(obj, traco, preench, largura)

    def texto(self, txt, px, py, tam, cor, negrito=False, ang=0.0, alinhar="E", larg_max=None):
        """Texto com a linha de base em (px, py) na pagina exibida; ang em graus no sentido anti-horario visual."""
        if not txt:
            return 0.0
        tam, largura = self.medir(txt, tam, negrito, larg_max)
        obj = self._novo_texto(txt, tam, negrito)
        dx = {"E": 0.0, "C": -largura / 2.0, "D": -largura}.get(alinhar, 0.0)
        t = math.radians(ang)
        ct, st = math.cos(t), math.sin(t)
        # glifo (gx, gy para cima) -> exibida (y para baixo), girado e com a ancora deslocada pelo alinhamento
        D = (ct, -st, -st, -ct, px + dx * ct, py - dx * st)
        c.FPDFPageObj_Transform(obj, *mul(self.M, D))
        c.FPDFPageObj_SetFillColor(obj, *cor)
        c.FPDFPage_InsertObject(self.raw, obj)
        self.mudou = True
        return largura

    def _novo_texto(self, txt, tam, negrito):
        obj = c.FPDFPageObj_NewTextObj(self.doc.raw, FONTE_N if negrito else FONTE, ctypes.c_float(tam))
        buf = ctypes.create_string_buffer((txt + "\x00").encode("utf-16-le"))
        c.FPDFText_SetText(obj, ctypes.cast(buf, c.FPDF_WIDESTRING))
        return obj

    def medir(self, txt, tam, negrito=False, larg_max=None):
        """Largura do texto (pt); com larg_max reduz o tamanho ate caber."""
        obj = self._novo_texto(txt, tam, negrito)
        l, b, r, t = ctypes.c_float(), ctypes.c_float(), ctypes.c_float(), ctypes.c_float()
        c.FPDFPageObj_GetBounds(obj, l, b, r, t)
        c.FPDFPageObj_Destroy(obj)
        largura = max(0.0, r.value - l.value)
        if larg_max and largura > larg_max > 0:
            tam = max(3.0, tam * larg_max / largura)
            largura = larg_max
        return tam, largura

    def gravar(self):
        if self.mudou:
            c.FPDFPage_GenerateContent(self.raw)


# ---------------------------------------------------------------------- formas
def elipse(cx, cy, rx, ry):
    k = 0.5522847498
    return [(cx + rx, cy), (cx + rx, cy + k * ry, cx + k * rx, cy + ry, cx, cy + ry),
            (cx - k * rx, cy + ry, cx - rx, cy + k * ry, cx - rx, cy),
            (cx - rx, cy - k * ry, cx - k * rx, cy - ry, cx, cy - ry),
            (cx + k * rx, cy - ry, cx + rx, cy - k * ry, cx + rx, cy)]


def retangulo(x, y, w, h, r=0.0):
    if r <= 0:
        return [(x, y), (x + w, y), (x + w, y + h), (x, y + h)]
    r = min(r, w / 2.0, h / 2.0)
    k = 0.5522847498 * r
    return [(x + r, y), (x + w - r, y), (x + w - r + k, y, x + w, y + r - k, x + w, y + r), (x + w, y + h - r),
            (x + w, y + h - r + k, x + w - r + k, y + h, x + w - r, y + h), (x + r, y + h),
            (x + r - k, y + h, x, y + h - r + k, x, y + h - r), (x, y + r), (x, y + r - k, x + r - k, y, x + r, y)]


def nuvem(x, y, w, h):
    """Borda de nuvem de revisao: arcos para fora ao longo do retangulo."""
    passo = max(8.0, min(w, h) / 5.0)
    pts = [(x, y)]
    lados = [((x, y), (x + w, y), (0, -1)), ((x + w, y), (x + w, y + h), (1, 0)),
             ((x + w, y + h), (x, y + h), (0, 1)), ((x, y + h), (x, y), (-1, 0))]
    for (ax, ay), (bx, by), (nx, ny) in lados:
        L = math.hypot(bx - ax, by - ay)
        n = max(1, int(round(L / passo)))
        for i in range(n):
            sx, sy = ax + (bx - ax) * i / n, ay + (by - ay) * i / n
            ex, ey = ax + (bx - ax) * (i + 1) / n, ay + (by - ay) * (i + 1) / n
            b = L / n * 0.55
            pts.append((sx + nx * b, sy + ny * b, ex + nx * b, ey + ny * b, ex, ey))
    return pts


def caixa(pg, g, padrao=(0.3, 0.08)):
    x, y = float(g.get("x", 0)), float(g.get("y", 0))
    w, h = float(g.get("w", padrao[0]) or padrao[0]), float(g.get("h", padrao[1]) or padrao[1])
    return x * pg.W, y * pg.H, w * pg.W, h * pg.H


# ---------------------------------------------------------------------- partes
def marca_dagua(pg, m):
    txt = m.get("texto") or ""
    if not txt:
        return
    pos = (m.get("posicao") or "CENTRO").upper()
    cor = cor_hex(m.get("cor"), float(m.get("opacidade") or 0.15))
    esc = pg.W / 595.0
    tam = max(5.0, float(m.get("tamanho") or 36) * esc)
    if pos in ("CABECALHO", "RODAPE"):
        tam = min(tam, 14 * esc + 4)
        tam, _ = pg.medir(txt, tam, True, pg.W * 0.94)
        # rodape: acima da linha de controle da copia
        y = pg.H * 0.015 + tam if pos == "CABECALHO" else pg.H * 0.985 - 16 * max(0.6, min(1.6, pg.W / 595.0))
        pg.texto(txt, pg.W / 2.0, y, tam, cor, True, 0.0, "C")
        return
    ang = float(m.get("rotacao") or 0)
    r = math.radians(abs(ang))
    celulas = [(0.5, 0.5)]
    fator = 1.0
    if pos == "MOSAICO":
        celulas = [((i % 3) * 0.333 + 0.1665, (i // 3) * 0.25 + 0.125) for i in range(12)]
        fator = 1.0 / 3.0
        tam *= 0.45
    lim = 0.9 * fator * min(pg.W / math.cos(r) if math.cos(r) > 0.01 else 1e9, pg.H / math.sin(r) if math.sin(r) > 0.01 else 1e9)
    if pos == "MOSAICO":
        lim = max(lim, pg.W * 0.3)
    tam, larg = pg.medir(txt, tam, True, lim)
    t = math.radians(ang)
    for (u, v) in celulas:
        cx, cy = u * pg.W, v * pg.H
        # centraliza: desloca meia largura no sentido da linha e um terco do corpo para baixo da linha
        bx = cx - math.cos(t) * larg / 2.0 + math.sin(t) * tam * 0.35
        by = cy + math.sin(t) * larg / 2.0 + math.cos(t) * tam * 0.35
        pg.texto(txt, bx, by, tam, cor, True, ang, "E")


def linhas_carimbo(cb, rotulos):
    ls = cb.get("linhas") or []
    data = next((l for l in ls if l.get("campo") == "DATA"), None)
    hora = next((l for l in ls if l.get("campo") == "HORA"), None)
    out = []
    for l in ls:
        campo = l.get("campo")
        if campo == "HORA" and data:
            continue
        if campo == "DATA":
            out.append(u"%s: %s%s" % (rotulos.get("DATA", "Data"), l.get("valor", ""), (" " + hora.get("valor", "")) if hora else ""))
            continue
        rot = l.get("rotulo") if campo == "DIGITADO" else rotulos.get(campo, campo)
        out.append(u"%s: %s" % (rot, l.get("valor", "")))
    return out


def carimbo(pg, item, rotulos):
    g = item.get("geometria") or {}
    cb = g.get("carimbo") or {}
    x, y, w, h = caixa(pg, g)
    corc = cor_hex(cb.get("cor") or "#1e88e5")
    fundo = (255, 255, 255, 235)
    forma = (cb.get("formato") or "RETANGULO").upper()
    e = pg.W / 1000.0  # o visualizador desenha em 1000 unidades na largura da pagina
    if forma == "CIRCULO":
        pg.caminho([(elipse(x + w / 2, y + h / 2, w / 2, h / 2), True)], corc, fundo, 2.2 * e + 0.6)
        pg.caminho([(elipse(x + w / 2, y + h / 2, max(1, w / 2 - 5 * e), max(1, h / 2 - 5 * e)), True)], corc, None, 0.9 * e + 0.3)
    else:
        r = 12 * e if forma == "ARREDONDADO" else 2 * e
        pg.caminho([(retangulo(x, y, w, h, r), True)], corc, fundo, 2.2 * e + 0.6)
        pg.caminho([(retangulo(x + 4 * e, y + 4 * e, max(1, w - 8 * e), max(1, h - 8 * e), max(0, r - 3 * e)), True)], corc, None, 0.9 * e + 0.3)
    linhas = linhas_carimbo(cb, rotulos)
    tt, tl = 17 * e, 12 * e
    util = w * (0.72 if forma == "CIRCULO" else 0.92)
    # bloco centralizado na altura: titulo (corpo tt) e as linhas (corpo tl), pelas linhas de base
    altura = tt * 0.95 + len(linhas) * tl * 1.3
    yy = y + (h - altura) / 2.0 + tt * 0.75
    titulo = (cb.get("titulo") or "").upper()
    pg.texto(titulo, x + w / 2, yy, tt, corc, True, 0, "C", util)
    yy += tt * 0.2
    for l in linhas:
        yy += tl * 1.3
        pg.texto(l, x + w / 2, yy, tl, corc, False, 0, "C", util)


def marcacao(pg, item):
    g = item.get("geometria") or {}
    k = (item.get("ferramenta") or "").upper()
    corm = cor_hex(item.get("cor") or "#e53935")
    lw = max(0.8, pg.W / 1000.0 * 2.0)
    pts = [(float(p[0]) * pg.W, float(p[1]) * pg.H) for p in (g.get("pontos") or [])]
    ancora = None
    if k == "NOTA":
        px, py = float(g.get("x", 0)) * pg.W, float(g.get("y", 0)) * pg.H
        s = pg.W / 1000.0 * 26
        pg.caminho([([(px, py), (px - s * 0.42, py - s), (px + s * 0.42, py - s)], True)], None, corm, 0)
        pg.caminho([(elipse(px, py - s, s * 0.5, s * 0.5), True)], None, corm, 0)
        ancora = (px + s * 0.55, py - s * 1.2)
    elif k in ("LINHA", "SETA", "POLIGONO", "MAO_LIVRE") and len(pts) >= 2:
        fill = cor_hex(item.get("cor"), 0.08) if k == "POLIGONO" else None
        pg.caminho([(pts, k == "POLIGONO")], corm, fill, lw)
        if k == "SETA":
            (ax, ay), (bx, by) = pts[-2], pts[-1]
            ang = math.atan2(by - ay, bx - ax)
            L = pg.W / 1000.0 * 16
            pg.caminho([([(bx, by), (bx - L * math.cos(ang - 0.45), by - L * math.sin(ang - 0.45)),
                          (bx - L * math.cos(ang + 0.45), by - L * math.sin(ang + 0.45))], True)], corm, corm, lw / 2)
        ancora = (pts[0][0] + 4, pts[0][1] - 4)
    else:
        x, y, w, h = caixa(pg, g, (0.0, 0.0))
        if w <= 0 or h <= 0:
            return
        if k == "DESTAQUE":
            pg.caminho([(retangulo(x, y, w, h), True)], None, cor_hex(item.get("cor"), 0.32), 0)
        elif k == "ELIPSE":
            pg.caminho([(elipse(x + w / 2, y + h / 2, w / 2, h / 2), True)], corm, None, lw)
        elif k == "NUVEM":
            pg.caminho([(nuvem(x, y, w, h), True)], corm, None, lw)
        else:
            pg.caminho([(retangulo(x, y, w, h), True)], corm, None, lw)
        ancora = (x + w, y)
    # numero do comentario (o mesmo do resumo no fim)
    if ancora and item.get("numero"):
        r = pg.W / 1000.0 * 10
        cx, cy = ancora[0] + r, ancora[1] - r * 0.2
        pg.caminho([(elipse(cx, cy, r, r), True)], (255, 255, 255, 255), corm, 0.6)
        pg.texto(str(item["numero"]), cx, cy + r * 0.38, r * 1.05, (255, 255, 255, 255), True, 0, "C")


def qr_caminho(pg, conteudo, x, y, lado):
    q = segno.make(conteudo, error="m", boost_error=False)
    mat = q.matrix
    n = len(mat)
    borda = 2
    m = lado / float(n + 2 * borda)
    pg.caminho([(retangulo(x, y, lado, lado), True)], None, (255, 255, 255, 255), 0)
    sub = []
    for i, linha in enumerate(mat):
        j = 0
        while j < n:
            if linha[j]:
                k = j
                while k < n and linha[k]:
                    k += 1
                sub.append((retangulo(x + (borda + j) * m, y + (borda + i) * m, (k - j) * m, m), True))
                j = k
            else:
                j += 1
    pg.caminho(sub, None, (0, 0, 0, 255), 0)


def rodape(pg, rod):
    if not rod:
        return
    txt = rod.get("texto") or ""
    esc = max(0.6, min(1.6, pg.W / 595.0))
    tam = 6.2 * esc
    lado = 40 * esc if (rod.get("qr") and segno) else 0
    margem = 6 * esc
    if lado:
        qr_caminho(pg, rod["qr"], pg.W - margem - lado, pg.H - margem - lado, lado)
    larg_max = pg.W - 3 * margem - lado
    pg.texto(txt, margem, pg.H - margem - tam * 0.3, tam, (60, 60, 60, 230), False, 0, "E", larg_max)


def quebrar(pg, txt, tam, larg, negrito=False):
    out = []
    for par in (txt or "").replace("\r", "").split("\n"):
        atual = ""
        for palavra in par.split(" "):
            cand = (atual + " " + palavra).strip()
            if atual and pg.medir(cand, tam, negrito)[1] > larg:
                out.append(atual)
                atual = palavra
            else:
                atual = cand
        out.append(atual)
    return out


def resumo(doc, res, rod):
    """Paginas A4 no fim com a lista dos comentarios (numero, pagina, autor, data, situacao, texto, respostas)."""
    W, H = 595.0, 842.0
    linhas = res.get("linhas") or []
    i = 0
    total = 0
    while i < len(linhas) or total == 0:
        doc.new_page(W, H)
        pg = Pagina(doc, len(doc) - 1)
        total += 1
        y = 50.0
        pg.texto(res.get("titulo", "Comentarios"), 40, y, 15, (27, 94, 32, 255), True)
        y += 8
        pg.texto(res.get("subtitulo", ""), 40, y + 12, 8, (90, 90, 90, 255))
        y += 28
        # migracao 444 (manifesto de assinaturas): linhas de apresentacao antes da lista, so na 1a pagina
        if total == 1 and res.get("intro"):
            for par in res.get("intro") or []:
                for t in quebrar(pg, par, 8.5, W - 80):
                    pg.texto(t, 40, y, 8.5, (50, 50, 50, 255))
                    y += 11
            y += 8
            pg.caminho([([(40, y - 4), (W - 40, y - 4)], False)], (200, 200, 200, 255), None, 0.6)
            y += 6
        if not linhas:
            pg.texto(res.get("vazio", "-"), 40, y + 10, 9, (90, 90, 90, 255))
            rodape(pg, rod)
            pg.gravar()
            break
        while i < len(linhas):
            l = linhas[i]
            # sem "pagina" na linha (manifesto de assinaturas, migracao 444): o cabecalho nao mostra a pagina
            partes = [u"#%s" % l.get("numero")] + ([u"%s %s" % (res.get("pagina", "Pagina"), l.get("pagina"))] if l.get("pagina") not in (None, "") else []) \
                + [l.get("autor", ""), l.get("data", ""), l.get("situacao", "")]
            cab = u"  ·  ".join([x for x in partes if x])
            corpo = quebrar(pg, l.get("texto") or "", 9, W - 90)
            resp = []
            for r in (l.get("respostas") or [])[:30]:
                resp.extend(quebrar(pg, u"» %s (%s): %s" % (r.get("autor", ""), r.get("data", ""), r.get("texto", "")), 8, W - 110))
            alt = 14 + len(corpo) * 11.5 + len(resp) * 10.5 + 10
            if y + alt > H - 70 and y > 90:
                break
            cor = cor_hex(l.get("cor") or "#555555")
            pg.caminho([(elipse(46, y + 4, 5, 5), True)], None, cor, 0)
            pg.texto(cab, 58, y + 7.5, 8.5, (40, 40, 40, 255), True, 0, "E", W - 100)
            y += 14
            for t in corpo:
                y += 11.5
                pg.texto(t, 58, y, 9, (30, 30, 30, 255))
            for t in resp:
                y += 10.5
                pg.texto(t, 70, y, 8, (90, 90, 90, 255))
            y += 10
            pg.caminho([([(40, y - 4), (W - 40, y - 4)], False)], (220, 220, 220, 255), None, 0.5)
            i += 1
        rodape(pg, rod)
        pg.gravar()
    return total


def caixa_pagina(pp):
    """(x0, y0, largura, altura, rot) da pagina no pypdf (cropbox, que e o que se ve)."""
    cb = pp.cropbox
    x0, y0 = float(cb.left), float(cb.bottom)
    return x0, y0, float(cb.right) - x0, float(cb.top) - y0, int(pp.get("/Rotate", 0) or 0) % 360


def main():
    if len(sys.argv) < 4:
        print(json.dumps({"ok": False, "erro": "uso: entrada saida spec"}))
        return 2
    from pypdf import PdfReader, PdfWriter
    from pypdf.generic import ArrayObject, DecodedStreamObject, DictionaryObject, NameObject, RectangleObject
    inicio = time.time()
    with open(sys.argv[3], "rb") as f:
        spec = json.loads(f.read().decode("utf-8"))
    por_pagina = {}
    for it in spec.get("itens") or []:
        por_pagina.setdefault(int(it.get("pagina") or 1), []).append(it)
    marcas = spec.get("marcas") or []
    rod = spec.get("rodape")
    rotulos = spec.get("rotulos") or {}

    leitor = PdfReader(sys.argv[1])
    n = len(leitor.pages)
    geos = [caixa_pagina(leitor.pages[i]) for i in range(n)]

    # 1) folhas de sobreposicao desenhadas com o pdfium: uma comum por formato de pagina (marcas + rodape)
    #    e uma por pagina que tem carimbo ou marcacao (so os itens); depois as paginas do resumo.
    sob = pdfium.PdfDocument.new()
    comum, idx_comum, idx_item = {}, {}, {}
    for i, (x0, y0, wu, hu, rot) in enumerate(geos):
        k = (round(wu, 1), round(hu, 1), rot)
        if k not in comum and (marcas or rod):
            sob.new_page(wu, hu)
            pg = Pagina(sob, len(sob) - 1, (rot, wu, hu))
            for m in marcas:
                marca_dagua(pg, m)
            rodape(pg, rod)
            pg.gravar()
            comum[k] = len(sob) - 1
        idx_comum[i] = comum.get(k)
        if por_pagina.get(i + 1):
            sob.new_page(wu, hu)
            pg = Pagina(sob, len(sob) - 1, (rot, wu, hu))
            for it in por_pagina[i + 1]:
                try:
                    if (it.get("ferramenta") or "").upper() == "CARIMBO":
                        carimbo(pg, it, rotulos)
                    else:
                        marcacao(pg, it)
                except Exception as e:  # uma marcacao com defeito nao derruba a copia
                    sys.stderr.write("item %s: %s\n" % (it.get("numero"), e))
            pg.gravar()
            idx_item[i] = len(sob) - 1
    inicio_resumo = len(sob)
    extras = resumo(sob, spec["resumo"], rod) if spec.get("resumo") else 0
    tmp = sys.argv[2] + ".sob.pdf"
    sob.save(tmp)
    sob.close()

    # 2) o original recebe as folhas como Form XObject, sem reescrever o conteudo das paginas (rapido em PDF grande)
    folhas = PdfReader(tmp)
    try:
        escritor = PdfWriter(clone_from=leitor)
    except Exception:
        # pypdf 3.x falha quando o /Info do PDF e direto (nao referenciado): copia so a raiz do documento
        escritor = PdfWriter()
        escritor.clone_reader_document_root(leitor)
    cache = {}

    def xobjeto(j):
        if j not in cache:
            fp = folhas.pages[j]
            xo = DecodedStreamObject()
            xo.set_data(fp.get_contents().get_data() if fp.get_contents() is not None else b"")
            res = fp.get("/Resources")
            xo.update({NameObject("/Type"): NameObject("/XObject"), NameObject("/Subtype"): NameObject("/Form"),
                       NameObject("/BBox"): RectangleObject([0, 0, float(fp.mediabox.width), float(fp.mediabox.height)]),
                       NameObject("/Resources"): (res.get_object().clone(escritor) if res is not None else DictionaryObject())})
            cache[j] = escritor._add_object(xo)
        return cache[j]

    for i, pagina in enumerate(escritor.pages):
        nomes = []
        for j in (idx_comum.get(i), idx_item.get(i)):
            if j is not None:
                nomes.append(xobjeto(j))
        if not nomes:
            continue
        res = pagina.get("/Resources")
        res = res.get_object() if res is not None else DictionaryObject()
        res = DictionaryObject(res)  # copia rasa (recursos podem ser compartilhados entre paginas)
        xos = res.get("/XObject")
        xos = DictionaryObject(xos.get_object()) if xos is not None else DictionaryObject()
        x0, y0 = geos[i][0], geos[i][1]
        ops = b"Q "
        k = 0
        for ref in nomes:
            # nome livre: um PDF que ja passou por aqui (o de emissao da assinatura) tem /GPCopia0, que nao pode ser trocado
            while NameObject("/GPCopia%d" % k) in xos:
                k += 1
            nome = "/GPCopia%d" % k
            k += 1
            xos[NameObject(nome)] = ref
            ops += ("q 1 0 0 1 %.4f %.4f cm %s Do Q " % (x0, y0, nome)).encode("ascii")
        res[NameObject("/XObject")] = xos
        pagina[NameObject("/Resources")] = escritor._add_object(res)
        antes = DecodedStreamObject(); antes.set_data(b"q ")
        depois = DecodedStreamObject(); depois.set_data(ops)
        cont = pagina.get("/Contents")
        lista = ArrayObject([escritor._add_object(antes)])
        if cont is not None:
            co = cont.get_object()
            if isinstance(co, ArrayObject):
                lista.extend(co)
            else:
                lista.append(cont if hasattr(cont, "idnum") else escritor._add_object(co))
        lista.append(escritor._add_object(depois))
        pagina[NameObject("/Contents")] = lista

    for j in range(inicio_resumo, inicio_resumo + extras):
        escritor.add_page(folhas.pages[j])
    with open(sys.argv[2], "wb") as f:
        escritor.write(f)
    try:
        import os
        os.remove(tmp)
    except Exception:
        pass
    print(json.dumps({"ok": True, "paginas": n, "extras": extras, "segundos": round(time.time() - inicio, 2)}))
    return 0


if __name__ == "__main__":
    sys.exit(main())
