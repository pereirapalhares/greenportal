# -*- coding: utf-8 -*-
"""
Planilha (xlsx, xls, xlsm, ods...) -> PDF para o visualizador do GreenPortal (30/12/2026).
Roda com o Python que vem junto com o LibreOffice (C:\\Program Files\\LibreOffice\\program\\python.exe), chamado por
scripts/visualizador-worker.php (serviço do Agendador do Windows). Antes as planilhas viravam HTML e perdiam formas,
imagens, caixas de marcar e o layout de impressão.
  - abre só para leitura, sem macros e sem atualizar links externos;
  - tira as abas ocultas (só na memória: o arquivo nunca é gravado);
  - aba sem escala de impressão própria passa a "ajustar à largura de 1 página" (sem isso uma planilha larga se espalha
    por dezenas de páginas, com colunas cortadas); aba com escala ou páginas definidas no Excel fica como está;
  - PDF com imagens sem perda e fontes embutidas.
Uso: python visualizador_planilha_pdf.py <soffice.exe> <pasta do perfil> <entrada> <saida.pdf>
Saída 0 = ok; diferente de 0 = falhou (o serviço tenta a conversão simples do LibreOffice).
"""
import os
import subprocess
import sys
import time

import uno
from com.sun.star.beans import PropertyValue


def pv(nome, valor):
    p = PropertyValue()
    p.Name = nome
    p.Value = valor
    return p


def converter(soffice, perfil, entrada, saida):
    pipe = 'gpplanilha%d' % os.getpid()
    proc = subprocess.Popen([soffice, '-env:UserInstallation=' + uno.systemPathToFileUrl(os.path.abspath(perfil)), '--headless', '--invisible',
                             '--norestore', '--nologo', '--nodefault', '--nolockcheck', '--nofirststartwizard',
                             '--accept=pipe,name=%s;urp;' % pipe], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    desk = None
    try:
        ctx = uno.getComponentContext()
        resolvedor = ctx.ServiceManager.createInstanceWithContext('com.sun.star.bridge.UnoUrlResolver', ctx)
        rctx = None
        for _ in range(120):
            try:
                rctx = resolvedor.resolve('uno:pipe,name=%s;urp;StarOffice.ComponentContext' % pipe)
                break
            except Exception:
                if proc.poll() is not None:
                    raise RuntimeError('o LibreOffice fechou ao iniciar')
                time.sleep(0.5)
        if rctx is None:
            raise RuntimeError('o LibreOffice não respondeu')
        desk = rctx.ServiceManager.createInstanceWithContext('com.sun.star.frame.Desktop', rctx)
        doc = desk.loadComponentFromURL(uno.systemPathToFileUrl(os.path.abspath(entrada)), '_blank', 0, (
            pv('Hidden', True), pv('ReadOnly', True), pv('MacroExecutionMode', 0), pv('UpdateDocMode', 0)))
        if doc is None:
            raise RuntimeError('não foi possível abrir a planilha')
        try:
            abas = doc.Sheets
            for nome in list(abas.ElementNames):
                if abas.Count > 1 and not abas.getByName(nome).IsVisible:
                    abas.removeByName(nome)
            estilos = doc.StyleFamilies.getByName('PageStyles')
            vistos = set()
            for i in range(abas.Count):
                nome_estilo = abas.getByIndex(i).PageStyle
                if nome_estilo in vistos:
                    continue
                vistos.add(nome_estilo)
                st = estilos.getByName(nome_estilo)
                if st.ScaleToPagesX == 0 and st.ScaleToPagesY == 0 and st.ScaleToPages == 0 and st.PageScale == 100:
                    st.ScaleToPagesX = 1
                    st.ScaleToPagesY = 0
            # sem os comentários das células: no PDF eles viram ícones de nota em cima dos cabeçalhos (no Excel só aparecem ao passar o mouse)
            opcoes = (pv('ReduceImageResolution', False), pv('Quality', 100), pv('EmbedStandardFonts', True),
                      pv('ExportNotes', False), pv('ExportNotesInMargin', False), pv('ExportNotesPages', False))
            doc.storeToURL(uno.systemPathToFileUrl(os.path.abspath(saida)), (
                pv('FilterName', 'calc_pdf_Export'), pv('FilterData', uno.Any('[]com.sun.star.beans.PropertyValue', opcoes))))
        finally:
            doc.close(True)
    finally:
        try:
            if desk is not None:
                desk.terminate()
        except Exception:
            pass
        for _ in range(20):
            if proc.poll() is not None:
                break
            time.sleep(0.25)
        if proc.poll() is None:
            proc.kill()


if __name__ == '__main__':
    if len(sys.argv) != 5:
        sys.stderr.write('uso: visualizador_planilha_pdf.py <soffice> <perfil> <entrada> <saida.pdf>\n')
        sys.exit(2)
    try:
        converter(*sys.argv[1:5])
    except Exception as e:  # o serviço lê a mensagem e tenta a conversão simples
        sys.stderr.write('falha na planilha: %s\n' % e)
        sys.exit(1)
    if not os.path.isfile(sys.argv[4]) or os.path.getsize(sys.argv[4]) == 0:
        sys.stderr.write('falha na planilha: PDF vazio\n')
        sys.exit(1)
    sys.exit(0)
