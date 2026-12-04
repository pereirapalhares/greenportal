/* Tela de login com vitrine (04/12/2026): senha, idioma, última empresa/usuário, logo da empresa e escala do mapa. */
(function () {
    'use strict';

    // Mostrar / ocultar a senha
    var botaoSenha = document.querySelector('[data-gl-senha]');
    if (botaoSenha) {
        botaoSenha.addEventListener('click', function () {
            var campo = document.getElementById('senha');
            if (!campo) return;
            var mostrando = campo.type === 'text';
            campo.type = mostrando ? 'password' : 'text';
            botaoSenha.textContent = mostrando ? botaoSenha.dataset.textoMostrar : botaoSenha.dataset.textoOcultar;
            botaoSenha.setAttribute('aria-label', mostrando ? botaoSenha.dataset.dicaMostrar : botaoSenha.dataset.dicaOcultar);
            botaoSenha.setAttribute('aria-pressed', mostrando ? 'false' : 'true');
        });
    }

    // Trocar o idioma recarrega a tela no idioma escolhido (o servidor lembra a escolha)
    var idioma = document.getElementById('idioma');
    if (idioma) {
        idioma.addEventListener('change', function () {
            // Prévia dentro de Segurança › Login: quem troca o idioma é a tela de edição (mantém os textos da tela)
            if (document.body.dataset.previa && window.parent !== window) {
                window.parent.postMessage({ glPreviaIdioma: idioma.value }, window.location.origin);
                return;
            }
            var url = new URL(window.location.href);
            url.searchParams.set('idioma', idioma.value);
            url.searchParams.delete('erro');
            window.location.href = url.toString();
        });
    }

    // Última empresa e usuário usados neste navegador; logo da empresa escolhida
    var chave = 'greenportal.login.context';
    var empresa = document.getElementById('empresa');
    var usuario = document.getElementById('userid');
    var form = document.querySelector('.gl-form');
    if (empresa && usuario && form) {
        try {
            var salvo = JSON.parse(window.localStorage.getItem(chave) || '{}');
            var travada = empresa.hasAttribute('data-empresa-link');
            if (!travada && salvo.empresa && Array.prototype.some.call(empresa.options, function (o) { return o.value === salvo.empresa; })) empresa.value = salvo.empresa;
            if (salvo.userid && !usuario.value) usuario.value = salvo.userid;
        } catch (e) { /* armazenamento indisponível */ }
        form.addEventListener('submit', function () {
            try { window.localStorage.setItem(chave, JSON.stringify({ empresa: empresa.value, userid: usuario.value })); } catch (e) { /* armazenamento indisponível */ }
        });
        var caixaLogo = document.getElementById('loginEmpresaLogo');
        var logo = caixaLogo ? caixaLogo.querySelector('img') : null;
        var mostrarLogo = function () {
            if (!logo) return;
            caixaLogo.hidden = true;
            if (!empresa.value) { logo.removeAttribute('src'); return; }
            logo.src = 'logo_empresa.php?e=' + encodeURIComponent(empresa.value);
        };
        if (logo) {
            logo.addEventListener('load', function () { caixaLogo.hidden = false; });
            logo.addEventListener('error', function () { caixaLogo.hidden = true; });
            empresa.addEventListener('change', mostrarLogo);
            mostrarLogo();
        }
    }

    // Mapa: escala para caber na coluna; abaixo de 700 px vira lista (sem linhas, com o detalhe visível)
    var mapa = document.querySelector('.gl-mapa');
    var palco = mapa ? mapa.querySelector('.gl-palco') : null;
    if (mapa && palco) {
        var ajustar = function () {
            var largura = mapa.clientWidth;
            if (largura < 700) {
                mapa.classList.add('gl-lista');
                palco.style.transform = '';
                mapa.style.height = '';
                return;
            }
            mapa.classList.remove('gl-lista');
            var escala = Math.min(1, largura / 868);
            palco.style.transform = escala < 1 ? 'scale(' + escala + ')' : '';
            mapa.style.height = Math.ceil(palco.offsetHeight * escala) + 'px';
        };
        ajustar();
        if (window.ResizeObserver) new ResizeObserver(ajustar).observe(mapa);
        else window.addEventListener('resize', ajustar);
    }
}());
