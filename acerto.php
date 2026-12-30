<?php
require_once __DIR__ . '/config.php';
$pf_pagina = 'acerto';
$pf_perm_pagina = 'acerto';
include('nav/header.php');
?>
<body data-ext="<?= pf_h($ext_mk) ?>">
<?php include('../../topo.php'); ?>

<div class="container-fluid px-3 py-0 pf-wrap">
<?php include('nav/abas.php'); ?>
<?php if (!$pf_bloqueado): ?>

    <form class="pf-filtros" role="search" onsubmit="return false">
        <div class="lc-filter-group ab-busca">
            <label class="lc-filter-label" for="f-cli">Cliente</label>
            <input type="search" class="lc-input-date" id="f-cli" maxlength="60" placeholder="Nome, login ou CPF" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ab-sug">
            <div class="ab-sug" id="ab-sug" style="display:none"></div>
        </div>
        <div class="lc-filter-group"><label class="lc-filter-label" for="f-volta">Volta a usar em</label><input type="date" class="lc-input-date" id="f-volta"></div>
        <label class="pf-chk ab-chk"><input type="checkbox" id="f-juros"> Cobrar multa e juros do boleto</label>
        <div class="pf-selo"><button type="button" class="lc-btn-outline" id="btn-limpar">Limpar</button></div>
    </form>

    <div id="ab-inicio">
        <div class="lc-section-panel pf-painel">
            <div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-lock"></i> <span id="ab-fila-tit">Bloqueados</span> <span class="pf-pergunta">clique para calcular</span></span><span class="lc-badge-count" id="ab-qtd">–</span></div>
            <div class="lc-table-wrap" style="min-height:0"><table class="lc-table pf-tabela ab-tab">
                <thead><tr><th scope="col">Cliente</th><th scope="col">Bloqueado desde</th><th class="num" scope="col">Dias</th><th class="num prio-6" scope="col">Dívida no sistema</th><th class="num" scope="col">Acerto se voltar hoje</th></tr></thead>
                <tbody id="ab-fila"><tr><td colspan="5" class="lc-loading">Carregando...</td></tr></tbody></table></div>
        </div>
        <div class="lc-section-panel pf-painel">
            <div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-journal-check"></i> Acertos registrados <span class="pf-pergunta">os 30 últimos</span></span></div>
            <div class="lc-table-wrap" style="min-height:0"><table class="lc-table pf-tabela ab-tab">
                <thead><tr><th scope="col">Cliente</th><th scope="col">Registrado</th><th class="prio-6" scope="col">Por</th><th class="num" scope="col">Cobrar</th><th class="num prio-6" scope="col">Desconto</th><th scope="col">Situação</th></tr></thead>
                <tbody id="ab-regs"></tbody></table></div>
        </div>
    </div>
    <div id="ab-res"></div>

<?php endif; ?>
</div>

<?php include('../../baixo.php'); ?>
<?php include('nav/comum.php'); ?>

<?php if (!$pf_bloqueado): ?>
<script src="../../menu.js<?= $ext_mk ?>"></script>
<script>
(function () {
    var INI = null, ATUAL = null, LOGIN = null, REG = null, FORA = [], SEQ = 0, SB = 0, esc = PF.esc;
    var STATUS = { ok: ['ok', 'Conferido'], pendente: ['aviso', 'Falta concluir'], diferente: ['erro', 'Valor diferente'] };

    function dias(n) { return PF.num(n) + (n === 1 ? ' dia' : ' dias'); }
    function ddmm(s) { return s.slice(8, 10) + '/' + s.slice(5, 7); }
    function ts(s) { return Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) / 864e5; }
    function porDia(l, div) { return (l.mensal / div).toFixed(3).replace('.', ','); }
    function usa(d) { return d.linhas.filter(function (l) { return l.incl; }); }
    function parou(d) { return d.blocos.some(function (b) { return b.vale && b.tipo === 'desativado'; }) ? 'sem acesso' : 'bloqueado'; }

    // ------------------------------------------------------------------ inicio
    function carregarInicio() {
        PF.api('acerto.inicio').then(function (d) {
            var primeiro = !INI;
            INI = d;
            if (primeiro) { $('#f-volta').val(d.hoje); $('#f-juros').prop('checked', d.juros); }
            $('#ab-fila-tit').text('Bloqueados há ' + dias(d.minimo) + ' ou mais');
            $('#ab-qtd').text(PF.num(d.fila.length));
            $('#ab-fila').html(d.fila.map(function (l) {
                return '<tr class="pf-au-clic" tabindex="0" data-login="' + esc(l.login) + '"><td><b>' + esc(l.nome) + '</b><br><span class="pf-sub">' + esc(l.login) + '</span></td><td>' + PF.data(l.desde) + '</td><td class="num">' + PF.num(l.dias) +
                       '</td><td class="num prio-6">' + PF.brl(l.sistema) + '</td><td class="num"><b>' + PF.brl(l.agora) + '</b></td></tr>';
            }).join('') || '<tr><td colspan="5" class="lc-empty">Ninguém bloqueado há tanto tempo.</td></tr>');
            $('#ab-regs').html(d.registrados.map(function (r) {
                return '<tr class="pf-au-clic" tabindex="0" data-reg="' + r.id + '"><td><b>' + esc(r.nome) + '</b><br><span class="pf-sub">' + esc(r.login) + '</span></td><td>' + PF.dataHora(r.criado_em) + '</td><td class="prio-6">' + esc(r.usuario) + '</td><td class="num"><b>' + PF.brl(r.agora) +
                       '</b></td><td class="num prio-6">' + PF.brl(r.desconto) + '</td><td class="pf-quebra">' + selo(r.status) + (r.motivos.length ? '<br><span class="pf-sub">' + r.motivos.map(esc).join('<br>') + '</span>' : '') + '</td></tr>';
            }).join('') || '<tr><td colspan="6" class="lc-empty">Nenhum acerto registrado ainda.</td></tr>');
        }).catch(function (e) { $('#ab-fila').html('<tr><td colspan="5" class="lc-empty">' + esc(e.mensagem) + '</td></tr>'); });
    }
    function selo(s) { return '<span class="pf-res ' + STATUS[s][0] + '">' + STATUS[s][1] + '</span>'; }

    // ------------------------------------------------------------------ conta
    function params() { return { login: LOGIN, volta: $('#f-volta').val(), juros: $('#f-juros').is(':checked') ? 1 : 0, fora: FORA.join(',') }; }

    function calcular() {
        if (!LOGIN) return;
        var s = ++SEQ;
        REG = null;
        PF.api('acerto.calcular', params()).then(function (d) { if (s === SEQ) mostrar(d); }).catch(function (e) {
            if (s !== SEQ) return;
            ATUAL = null;
            $('#ab-inicio').hide();
            $('#ab-res').html('<div class="pf-aviso erro"><i class="bi bi-exclamation-octagon"></i><div>' + esc(e.mensagem) + '</div></div>');
        });
    }
    function abrir(login, nome) {
        LOGIN = login; FORA = [];
        $('#f-cli').val(nome || login); fecharSug();
        calcular();
    }
    function abrirRegistro(id) {
        var s = ++SEQ;
        PF.loading('Abrindo o acerto...');
        PF.api('acerto.ver', { id: id }).then(function (d) {
            if (s !== SEQ) return;
            LOGIN = d.cliente.login; FORA = []; REG = d.registro.id;
            $('#f-cli').val(d.cliente.nome);
            mostrar(d);
        }).catch(PF.erro).finally(PF.fimLoading);
    }

    function regua(d) {
        var L = [], vistos = {};
        usa(d).forEach(function (l) { if (!vistos[l.fim]) { vistos[l.fim] = 1; L.push(l); } });
        L = L.slice(-8);
        if (!L.length || !d.blocos.length) return '';
        var a = ts(L[0].ini), z = Math.max.apply(null, L.map(function (l) { return ts(l.fim); })), T = z - a;
        function p(x) { return ((Math.min(Math.max(x, a), z) - a) / T * 100); }
        function faixa(cls, i, f, tit, txt) { return p(f) <= p(i) ? '' : '<i class="' + cls + '" style="left:' + p(i).toFixed(2) + '%;width:' + (p(f) - p(i)).toFixed(2) + '%" title="' + esc(tit) + '">' + (txt && p(f) - p(i) > 14 ? '<span>' + txt + '</span>' : '') + '</i>'; }
        return '<div class="ab-regua"><div class="ab-barra" role="img" aria-label="Dias com e sem acesso em cada fatura">' +
            L.map(function (l) { return faixa('us', ts(l.ini), ts(l.fim), 'Fatura de ' + PF.data(l.venc)); }).join('') +
            d.blocos.map(function (b) { return faixa('bl', ts(b.de), ts(b.ate), 'Sem acesso de ' + PF.data(b.de) + ' a ' + PF.data(b.ate), '<b class="bi bi-lock-fill"></b> ' + dias(b.dias)); }).join('') +
            L.slice(1).map(function (l) { return '<s style="left:' + p(ts(l.ini)).toFixed(2) + '%"></s>'; }).join('') + '</div><div class="ab-fat">' +
            L.map(function (l) { return '<div style="left:' + p(ts(l.ini)).toFixed(2) + '%;width:' + (p(ts(l.fim)) - p(ts(l.ini))).toFixed(2) + '%"><b>' + (l.uso ? dias(l.uso) : 'sem uso') + '</b><span>vence ' + ddmm(l.venc) + '</span></div>'; }).join('') +
            '</div><div class="pf-legenda" style="padding:8px 0 0"><span><i style="background:#1d9e75"></i>Com acesso</span><span><i style="background:#c0392b"></i>Bloqueado ou desativado</span></div></div>';
    }

    function acao(d, l) {
        var n = 'o título <b>' + l.id + '</b> (vence ' + PF.data(l.venc) + ')';
        if (l.acao === 'excluir') return { t: 'Excluir', c: 'erro', f: 'Excluir ' + n + '.', cp: 'Acerto de bloqueio: sem acesso de ' + PF.data(l.ini) + ' a ' + PF.data(l.fim), r: 'Copiar motivo' };
        if (l.acao === 'mudar') return { t: 'Mudar valor', c: 'aviso', f: 'Mudar ' + n + ' de ' + PF.brl(l.valor) + ' para <b>' + PF.brl(l.certo) + '</b>.', cp: l.uso + ' dias de uso (acerto de bloqueio)', r: 'Copiar observação' };
        return { t: l.fut ? 'Não mexer' : 'Receber inteiro', c: 'ok', f: l.fut ? '' : 'Receber ' + n + ' inteiro: ' + PF.brl(l.certo) + '.' };
    }

    function mensagem(d) {
        var v = usa(d).filter(function (l) { return !l.fut && l.certo > 0; }), x = d.proxima, m;
        if (!v.length) m = 'Olá, ' + d.cliente.nome.split(' ')[0] + '! Não há fatura vencida para acertar.';
        else {
            m = 'Olá, ' + d.cliente.nome.split(' ')[0] + '! Segue o acerto da sua internet:\n\n' + v.map(function (l) {
                return '• Vencimento ' + PF.data(l.venc) + ': ' + PF.brl(l.certo) + (l.acao === 'mudar' ? ' (' + dias(l.uso) + ' de uso)' : ''); }).join('\n');
            if (d.multa) m += '\n• Multa e juros: ' + PF.brl(d.multa);
            m += '\n\nTotal agora: ' + PF.brl(d.agora);
        }
        if (x) m += '\nPróxima fatura, em ' + PF.data(x.venc) + ': ' + PF.brl(x.certo) + (x.cheio ? '' : ' (' + dias(x.uso) + ' de uso)');
        if (d.desconto > 0) m += '\n\nOs dias em que você ficou ' + parou(d) + ' não foram cobrados.';
        return m;
    }

    function aviso(cls, ico, html) { return '<div class="pf-aviso ' + cls + '"><i class="bi ' + ico + '"></i><div>' + html + '</div></div>'; }

    function mostrar(d) {
        ATUAL = d;
        var c = d.cliente, s = d.situacao, x = d.proxima, r = d.registro, L = d.linhas, U = usa(d), h = '';
        var muda = U.some(function (l) { return l.acao !== 'receber'; }), vale = d.blocos.some(function (b) { return b.vale; });
        $('#ab-inicio').hide();
        $('#f-volta').val(d.volta).prop('disabled', !!r || s.tipo === 'liberado');
        $('#f-juros').prop('checked', d.juros).prop('disabled', !!r);

        if (r) h += aviso(r.status === 'diferente' ? 'erro' : 'info', 'bi-journal-check', '<b>Acerto registrado por ' + esc(r.usuario) + ' em ' + PF.dataHora(r.criado_em) + '.</b> ' +
            (r.substituido ? 'Foi refeito depois; este não vale mais.' : selo(r.status) + (r.motivos.length ? '<br>' + r.motivos.map(esc).join('<br>') : '')) +
            ' <button type="button" class="lc-btn-outline ab-mini" id="btn-refazer">Calcular de novo</button>');
        else (d.anteriores || []).slice(0, 1).forEach(function (a) {
            h += aviso('', 'bi-journal-check', '<b>Este cliente já tem um acerto</b>, registrado por ' + esc(a.usuario) + ' em ' + PF.dataHora(a.criado_em) + ': ' + PF.brl(a.agora) + '. ' + selo(a.status) +
                ' <button type="button" class="lc-btn-outline ab-mini" data-reg="' + a.id + '">Abrir</button>');
        });

        h += '<div class="lc-section-panel pf-painel"><div class="ab-topo"><div class="ab-quem"><h2>' + PF.linkCliente(c.uuid, c.nome) + '</h2><p>' + esc(c.login) + ' · plano ' + esc(c.plano) + (c.mensal ? ', ' + PF.brl(c.mensal) : '') + (c.dia ? ' · vence todo dia ' + c.dia : '') + '</p><p class="ab-sit">' +
            (s.tipo === 'liberado' ? '<span class="pf-res ok">Com acesso</span>' : '<span class="pf-res erro">' + (s.tipo === 'bloqueado' ? 'Bloqueado' : 'Desativado') + '</span> desde ' + PF.data(s.desde) + ', ' + dias(s.dias) + ' até a volta') + '</p></div>' +
            '<div class="ab-n ab-prin"><span>Cobrar agora</span><b>' + PF.brl(d.agora) + '</b><small>' + (d.multa ? 'inclui ' + PF.brl(d.multa) + ' de multa e juros' : 'faturas vencidas') + '</small></div>' +
            '<div class="ab-n"><span>Próxima fatura</span><b>' + (x ? PF.brl(x.certo) : '—') + '</b><small>' + (x ? 'vence ' + PF.data(x.venc) + (x.cheio ? ', valor normal' : ', ' + dias(x.uso) + ' de uso') : 'nenhuma gerada') + '</small></div>' +
            '<div class="ab-n"><span>Não cobrar</span><b>' + PF.brl(d.desconto) + '</b><small>dias sem acesso</small></div></div>' + regua(d) + '</div>';

        if (!L.length) h += aviso('info', 'bi-info-circle', '<b>Nenhuma mensalidade em aberto.</b> Não há o que acertar.');
        else if (!vale) h += aviso('info', 'bi-info-circle', '<b>Sem desconto.</b> ' + (d.blocos.length ? 'O maior período sem acesso foi de ' + dias(Math.max.apply(null, d.blocos.map(function (b) { return b.dias; }))) + '.' : 'Não há bloqueio registrado.') + ' Só há desconto a partir de ' + dias(d.minimo) + ' seguidos.');
        if (d.outros > 0) h += aviso('', 'bi-receipt', 'O cliente também deve <b>' + PF.brl(d.outros) + '</b> de serviços e outros títulos, que não entram nesta conta.');
        if (d.log_desde && L.length && L[0].ini < d.log_desde) h += aviso('', 'bi-clock-history', 'O histórico de bloqueios começa em ' + PF.data(d.log_desde) + '. Confira as faturas de antes disso.');

        if (L.length) {
            var base = c.mensal || L[0].mensal;
            h += '<div class="lc-section-panel pf-painel"><div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-calculator"></i> A conta, fatura por fatura</span><span class="pf-sub">1 dia = ' + PF.brl(base) + ' ÷ ' + d.divisor + ' = R$ ' + (base / d.divisor).toFixed(3).replace('.', ',') + '</span></div><div class="lc-table-wrap" style="min-height:0"><table class="lc-table pf-tabela ab-tab"><thead><tr>' +
                (r ? '' : '<th scope="col"><span class="ab-so">Incluir</span></th>') + '<th scope="col">Vencimento</th><th class="prio-6" scope="col">Período que ela cobra</th><th class="num" scope="col">Usou</th><th class="num prio-6" scope="col">Sem acesso</th><th class="num prio-7" scope="col">No sistema</th><th class="num prio-7" scope="col">Conta</th><th class="num" scope="col">Valor certo</th><th scope="col">O que fazer</th></tr></thead><tbody>' +
                L.map(function (l) {
                    var a = acao(d, l), nota = [];
                    if (l.fut) nota.push('a vencer');
                    if (l.repetido) nota.push('<b class="ab-al">outro título no mesmo período</b>');
                    if (l.remarcado) nota.push('<b class="ab-al">vencimento remarcado, confira o período</b>');
                    if (l.parcial) nota.push('já era proporcional');
                    return '<tr class="' + (l.fut ? 'ab-fut' : '') + (l.incl ? '' : ' ab-fora') + '">' + (r ? '' : '<td><input type="checkbox" data-inc="' + l.id + '"' + (l.incl ? ' checked' : '') + ' aria-label="Incluir o título ' + l.id + ' na conta"></td>') +
                        '<td class="pf-quebra"><b class="ab-dt">' + PF.data(l.venc) + '</b><br><span class="pf-sub">nº ' + l.id + (nota.length ? ' · ' + nota.join(' · ') : '') + '</span></td><td class="prio-6">' + ddmm(l.ini) + ' a ' + ddmm(l.fim) + '</td><td class="num">' + dias(l.uso) + '</td><td class="num prio-6">' + (l.blo ? dias(l.blo) : '—') +
                        '</td><td class="num prio-7">' + PF.brl(l.valor) + '</td><td class="num prio-7 pf-sub">' + (l.acao === 'receber' ? 'valor do título' : l.uso + ' × ' + porDia(l, d.divisor)) + '</td><td class="num"><b>' + PF.brl(l.certo) + '</b>' + (l.juros ? '<br><span class="pf-sub">+ ' + PF.brl(l.juros) + ' de atraso</span>' : '') +
                        '</td><td>' + (l.incl ? '<span class="pf-res ' + a.c + '">' + a.t + '</span>' : '<span class="pf-sub">fora da conta</span>') + '</td></tr>';
                }).join('') + '</tbody></table></div></div>';

            var P = U.map(function (l) { return acao(d, l); }).filter(function (a) { return a.f; });
            h += '<div class="ab-duas"><div class="lc-section-panel"><div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-list-check"></i> Faça no MK-AUTH</span></div><ol class="ab-passos">' +
                (!r && muda ? '<li><div>Registrar o acerto, no botão abaixo, <b>antes de mexer nos títulos</b>.</div></li>' : '') +
                P.map(function (a) { return '<li><div>' + a.f + '</div>' + (a.cp ? '<button type="button" class="lc-btn-outline" data-cp="' + esc(a.cp) + '"><i class="bi bi-clipboard"></i> ' + a.r + '</button>' : '') + '</li>'; }).join('') +
                (d.agora > 0 ? '<li><div>Dar baixa' + (s.tipo === 'liberado' ? '' : ' e liberar o acesso') + '.</div></li>' : '') + '</ol></div>' +
                '<div class="lc-section-panel"><div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-chat-left-text"></i> Mensagem para o cliente</span><button type="button" class="lc-btn-outline ab-mini" id="btn-msg"><i class="bi bi-clipboard"></i> Copiar</button></div><pre class="ab-msg" id="ab-msg">' + esc(mensagem(d)) + '</pre></div></div>';
            h += '<div class="ab-fim">' + (r || !muda ? '' : '<p>Ao registrar, fica salvo quem fez o acerto e o valor certo. A Auditoria deixa de acusar essas exclusões, e o acerto aparece como "valor diferente" se o pagamento não bater.</p>') +
                '<button type="button" class="lc-btn-outline" id="btn-pdf"><i class="bi bi-file-earmark-pdf-fill"></i> Gerar PDF</button>' + (r || !muda ? '' : '<button type="button" class="lc-btn-black" id="btn-reg"><i class="bi bi-check2"></i> Registrar acerto</button>') + '</div>';
        }
        $('#ab-res').html(h);
    }

    function copiar(t) {
        function velho() { // http sem TLS: o navegador nao libera navigator.clipboard
            var $t = $('<textarea style="position:fixed;opacity:0">').val(t).appendTo('body');
            $t[0].select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            $t.remove();
            PF.toast(ok ? 'ok' : 'erro', ok ? 'Copiado.' : 'O navegador não deixou copiar.');
        }
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(function () { PF.toast('ok', 'Copiado.'); }, velho);
        else velho();
    }

    function registrar() {
        PF.confirmar({ titulo: 'Registrar acerto', msg: 'Cobrar ' + PF.brl(ATUAL.agora) + ' de ' + ATUAL.cliente.nome + '?', sub: 'Fica salvo no seu nome. Os títulos continuam como estão: altere no MK-AUTH.', textoOk: 'Registrar' }).then(function (sim) {
            if (!sim) return;
            PF.loading('Gravando...');
            PF.api('acerto.registrar', params(), 'POST').then(function (d) {
                SEQ++; REG = d.registro.id;
                mostrar(d);
                PF.toast('ok', 'Acerto registrado.', 'Agora altere os títulos no MK-AUTH.');
            }).catch(PF.erro).finally(PF.fimLoading);
        });
    }
    function pdf() {
        var w = window.open('acerto_pdf.php?' + $.param(REG ? { id: REG } : params()), '_blank');
        if (!w) PF.toast('avis', 'O navegador bloqueou a nova aba.', 'Libere os pop-ups desta página.');
    }

    // ------------------------------------------------------------------ busca
    function fecharSug() { $('#ab-sug').hide(); $('#f-cli').attr('aria-expanded', 'false'); }
    function voltar() {
        SEQ++; LOGIN = ATUAL = REG = null; FORA = [];
        $('#ab-res').empty(); $('#ab-inicio').show();
        $('#f-volta, #f-juros').prop('disabled', false);
        if (INI) { $('#f-volta').val(INI.hoje); $('#f-juros').prop('checked', INI.juros); }
        carregarInicio();
    }

    $(function () {
        carregarInicio();
        var tm = null;
        $('#f-cli').on('input', function () {
            var q = $.trim(this.value), s = ++SB;
            clearTimeout(tm);
            if (q.length < 2) { fecharSug(); if (!q && LOGIN) voltar(); return; }
            tm = setTimeout(function () {
                PF.api('acerto.buscar', { q: q }).then(function (d) {
                    if (s !== SB) return;
                    $('#ab-sug').html(d.clientes.map(function (c) {
                        return '<button type="button" data-login="' + esc(c.login) + '" data-nome="' + esc(c.nome) + '"><b>' + esc(c.nome) + '</b>' + (!c.ativo ? ' <span class="pf-tag desat">desativado</span>' : (c.bloqueado ? ' <span class="pf-res erro">Bloqueado</span>' : '')) + '<small>' + esc(c.login) + ' · ' + esc(c.plano) + '</small></button>';
                    }).join('') || '<p>Nenhum cliente encontrado.</p>').show();
                    $('#f-cli').attr('aria-expanded', 'true');
                }).catch(PF.erro);
            }, 300);
        }).on('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); $('#ab-sug button').first().trigger('focus'); }
            if (e.key === 'Enter') $('#ab-sug:visible button').first().trigger('click');
            if (e.key === 'Escape') fecharSug();
        });
        $('#ab-sug').on('click', '[data-login]', function () { SB++; abrir($(this).attr('data-login'), $(this).attr('data-nome')); })
            .on('keydown', 'button', function (e) {
                if (e.key === 'ArrowDown') { e.preventDefault(); $(this).next().trigger('focus'); }
                if (e.key === 'ArrowUp') { e.preventDefault(); ($(this).prev().length ? $(this).prev() : $('#f-cli')).trigger('focus'); }
                if (e.key === 'Escape') { fecharSug(); $('#f-cli').trigger('focus'); }
            });
        $(document).on('click', function (e) { if (!$(e.target).closest('.ab-busca').length) fecharSug(); });
        $('#f-volta').on('change', function () { if (this.value) calcular(); });
        $('#f-juros').on('change', calcular);
        $('#btn-limpar').on('click', function () { $('#f-cli').val(''); fecharSug(); voltar(); });
        $('#ab-inicio').on('click keydown', 'tr[tabindex]', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter') return;
            if ($(this).attr('data-reg')) abrirRegistro($(this).attr('data-reg')); else abrir($(this).attr('data-login'), $(this).find('b').first().text());
        });
        $('#ab-res').on('change', '[data-inc]', function () {
            var id = +$(this).attr('data-inc');
            FORA = FORA.filter(function (x) { return x !== id; });
            if (!this.checked) FORA.push(id);
            calcular();
        }).on('click', 'button', function () {
            var $b = $(this);
            if ($b.attr('data-cp')) copiar($b.attr('data-cp'));
            else if ($b.attr('data-reg')) abrirRegistro($b.attr('data-reg'));
            else if (this.id === 'btn-msg') copiar($('#ab-msg').text());
            else if (this.id === 'btn-refazer') { FORA = []; $('#f-volta').val(INI ? INI.hoje : ''); calcular(); }
            else if (this.id === 'btn-pdf') pdf();
            else if (this.id === 'btn-reg') registrar();
        });
    });
})();
</script>
<?php endif; ?>
</body>
</html>
