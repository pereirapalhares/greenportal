# -*- coding: utf-8 -*-
"""
GreenPortal - visualizador unico, entrega 5 (migracao 442): fotos e imagens no visualizador novo.

Uso: python visualizador_imagem.py <imagem> <saida.pdf>

Embrulha a imagem num PDF de uma pagina, do tamanho da foto (150 dpi, ou o dpi da propria imagem entre 72 e 600), para que
fotos tenham no visualizador o mesmo tratamento dos PDFs: zoom, giro, comentarios, marcacoes, carimbos, marca d'agua e
copia controlada. JPEG entra como esta (sem recompressao); a orientacao da camera (EXIF) vira o /Rotate da pagina.
Demais formatos (PNG, GIF, BMP, WEBP) entram sem perda. Saida (stdout): JSON {ok, largura, altura, rotacao}.
Requer pypdfium2 e Pillow (ja usados no preparo). Compativel com Python 3.7.
"""
import json
import sys

import pypdfium2 as pdfium
from PIL import Image, ImageOps


def main():
    if len(sys.argv) < 3:
        print(json.dumps({"ok": False, "erro": "uso: imagem saida"}))
        return 2
    origem, saida = sys.argv[1], sys.argv[2]
    im = Image.open(origem)
    formato = (im.format or "").upper()
    try:
        orient = int((im.getexif() or {}).get(274, 1) or 1)
    except Exception:
        orient = 1
    dpi = 150.0
    try:
        d = float((im.info.get("dpi") or (0, 0))[0] or 0)
        if 72 <= d <= 600:
            dpi = d
    except Exception:
        pass
    jpeg_direto = formato == "JPEG" and im.mode in ("RGB", "L", "CMYK") and orient in (1, 3, 6, 8)
    rot = {3: 180, 6: 90, 8: 270}.get(orient, 0) if jpeg_direto else 0
    if not jpeg_direto:
        im = ImageOps.exif_transpose(im)
        im.seek(0) if hasattr(im, "seek") else None
        im = im.convert("RGBA") if im.mode in ("P", "LA", "RGBA", "PA") or "transparency" in im.info else im.convert("RGB")
        if im.mode == "RGBA":  # transparencia sobre fundo branco
            fundo = Image.new("RGB", im.size, (255, 255, 255))
            fundo.paste(im, mask=im.split()[3])
            im = fundo
    wpx, hpx = im.size
    w, h = wpx * 72.0 / dpi, hpx * 72.0 / dpi
    doc = pdfium.PdfDocument.new()
    page = doc.new_page(w, h)
    img = pdfium.PdfImage.new(doc)
    if jpeg_direto:
        img.load_jpeg(origem, pages=[page], inline=True)
    else:
        img.set_bitmap(pdfium.PdfBitmap.from_pil(im), pages=[page])
    img.set_matrix(pdfium.PdfMatrix().scale(w, h))
    page.insert_obj(img)
    page.gen_content()
    if rot:
        page.set_rotation(rot)
    doc.save(saida)
    print(json.dumps({"ok": True, "largura": round(w, 1), "altura": round(h, 1), "rotacao": rot}))
    return 0


if __name__ == "__main__":
    sys.exit(main())
