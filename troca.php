<?php
require_once __DIR__ . '/config.php';
$pf_pagina = 'troca';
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
        <div class="lc-filter-group" id="tv-gdia" style="display:none"><span class="lc-filter-label">Novo dia de vencimento</span><div class="tv-dias" id="tv-dias"></div></div>
        <div class="pf-selo"><button type="button" class="lc-btn-outline" id="btn-limpar">Limpar</button></div>
    </form>

    <div id="ab-inicio">
        <div class="lc-section-panel pf-painel">
            <div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-exclamation-triangle"></i> Trocas já feitas com valor errado <span class="pf-pergunta">últimos 6 meses; clique para conferir</span></span><span class="lc-badge-count" id="tv-qtd">–</span></div>
            <div class="lc-table-wrap" style="min-height:0"><table class="lc-table pf-tabela ab-tab">
                <thead><tr><th scope="col">Cliente</th><th scope="col">Troca</th><th class="prio-6" scope="col">Entre as faturas de</th><th class="num prio-6" scope="col">Cobrado</th><th class="num prio-6" scope="col">Certo</th><th class="num" scope="col">Diferença</th></tr></thead>
                <tbody id="tv-erradas"><tr><td colspan="6" class="lc-loading">Carregando...</td></tr></tbody></table></div>
        </div>
        <div class="lc-section-panel pf-painel">
            <div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-journal-check"></i> Trocas registradas <span class="pf-pergunta">as 30 últimas</span></span></div>
            <div class="lc-table-wrap" style="min-height:0"><table class="lc-table pf-tabela ab-tab">
                <thead><tr><th scope="col">Cliente</th><th scope="col">Troca</th><th class="prio-6" scope="col">Registrada</th><th class="prio-6" scope="col">Por</th><th class="num" scope="col">Fatura do ajuste</th><th scope="col">Situação</th></tr></thead>
                <tbody id="tv-regs"></tbody></table></div>
        </div>
    </div>
    <div id="ab-res"></div>

    <div class="lc-overlay" id="modal-disp"><div class="lc-modal-box sm" role="dialog" aria-modal="true" aria-labelledby="disp-tit">
        <div class="lc-modal-header lc-modal-header-dark"><span id="disp-tit">Dispensar a diferença</span><button type="button" class="lc-modal-close" aria-label="Fechar" onclick="PF.fecharModal('modal-disp')">&times;</button></div>
        <div class="lc-modal-body"><label class="lc-label" for="disp-mot">Motivo</label><textarea class="lc-input" id="disp-mot" rows="3" maxlength="300"></textarea><div class="lc-input-hint">Fica salvo no seu nome, e a Auditoria deixa de acusar esta troca.</div></div>
        <div class="lc-modal-footer"><button type="button" class="lc-btn-cancel" onclick="PF.fecharModal('modal-disp')">Cancelar</button><button type="button" class="lc-btn-confirm" id="disp-ok">Dispensar</button></div>
    </div></div>

<?php endif; ?>
</div>

<?php include('../../baixo.php'); ?>
<?php include('nav/comum.php'); ?>

<?php if (!$pf_bloqueado): ?>
<script src="../../menu.js<?= $ext_mk ?>"></script>
<script>
(function () {
    var INI = null, ATUAL = null, LOGIN = null, NOVO = '', OPCAO = '', NOVA = false, REG = null, SEQ = 0, esc = PF.esc, fecharSug = function () {};
    var STATUS = { ok: ['ok', 'Conferida'], aguardando: ['ok', 'Aguardando pagamento'], pendente: ['aviso', 'Falta concluir'], diferente: ['erro', 'Valor diferente'] };
    var TITULO = { ja: 'Já na próxima fatura', pular: 'Pular para o mês seguinte', depois: 'Manter a próxima e trocar depois' };
    var IMPEDIDO = {
        desativado: 'está desativado. Só dá para trocar o vencimento de cliente ativo.',
        cadastro: 'não tem os dados que a conta precisa. Confira o dia de vencimento e o plano no cadastro.',
        dias: 'não tem outro dia para escolher. O MK-AUTH só tem um dia de vencimento ligado nas Opções do provedor.',
        sem_fatura: 'ainda não teve nenhuma fatura. Mude o dia no cadastro antes de gerar os títulos.'
    };

    function dias(n) { return PF.num(n) + (n === 1 ? ' dia' : ' dias'); }
    function meses(n) { return n + (n === 1 ? ' mês' : ' meses'); }
    function ts(s) { return Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) / 864e5; }
    function ddmm(s) { return s.slice(8, 10) + '/' + s.slice(5, 7); }
    function porDia(v, div) { return (v / div).toFixed(3).replace('.', ','); }
    function tempo(f) { return f.meses ? meses(f.meses) + (f.dias ? ' + ' + dias(f.dias) : '') : dias(f.dias); }
    function selo(s) { return '<span class="pf-res ' + STATUS[s][0] + '">' + STATUS[s][1] + '</span>'; }
    function difTxt(v) { return '<b class="' + (v > 0 ? 'tv-falta' : 'tv-sobra') + '">' + (v > 0 ? 'faltou ' : 'cobrou a mais ') + PF.brl(Math.abs(v)) + '</b>'; }
    function aviso(cls, ico, html) { return '<div class="pf-aviso ' + cls + '"><i class="bi ' + ico + '"></i><div>' + html + '</div></div>'; }

    // ------------------------------------------------------------------ inicio
    function carregarInicio() {
        PF.api('troca.inicio').then(function (d) {
            INI = d;
            $('#tv-qtd').text(PF.num(d.erradas.length));
            $('#tv-erradas').html(d.erradas.map(function (f) {
                return '<tr class="pf-au-clic" tabindex="0" data-login="' + esc(f.login) + '"><td><b>' + esc(f.nome) + '</b><br><span class="pf-sub">' + esc(f.login) + '</span></td><td>dia ' + f.de + ' → ' + f.para + '</td><td class="prio-6">' + PF.data(f.venc_a) + ' e ' + PF.data(f.venc_b) +
                       '</td><td class="num prio-6">' + PF.brl(f.cobrado) + '</td><td class="num prio-6">' + PF.brl(f.certo) + '</td><td class="num">' + difTxt(f.dif) + '</td></tr>';
            }).join('') || '<tr><td colspan="6" class="lc-empty">Nenhuma troca com valor errado.</td></tr>');
            $('#tv-regs').html(d.registradas.map(function (r) {
                return '<tr class="pf-au-clic" tabindex="0" data-reg="' + r.id + '"><td><b>' + esc(r.nome) + '</b><br><span class="pf-sub">' + esc(r.login) + '</span></td><td>dia ' + r.de + ' → ' + r.para + (r.tipo === 'diferenca' ? '<br><span class="pf-sub">correção</span>' : '') + '</td><td class="prio-6">' + PF.dataHora(r.criado_em) + '</td><td class="prio-6">' + esc(r.usuario) +
                       '</td><td class="num"><b>' + (r.tipo === 'dispensa' ? '—' : PF.brl(r.certo)) + '</b></td><td class="pf-quebra">' + (r.tipo === 'dispensa' ? '<span class="pf-res ok">Dispensada</span>' : selo(r.status)) + (r.motivos.length ? '<br><span class="pf-sub">' + r.motivos.map(esc).join('<br>') + '</span>' : '') + '</td></tr>';
            }).join('') || '<tr><td colspan="6" class="lc-empty">Nenhuma troca registrada ainda.</td></tr>');
        }).catch(function (e) { $('#tv-erradas').html('<tr><td colspan="6" class="lc-empty">' + esc(e.mensagem) + '</td></tr>'); });
    }

    // ------------------------------------------------------------------ conta
    function params() { return { login: LOGIN, novo: NOVO, opcao: OPCAO }; }
    function calcular() {
        if (!LOGIN) return;
        var s = ++SEQ;
        REG = null;
        PF.api('troca.calcular', params()).then(function (d) { if (s === SEQ) mostrar(d); }).catch(function (e) {
            if (s !== SEQ) return;
            ATUAL = null;
            $('#ab-inicio').hide();
            $('#ab-res').html(aviso('erro', 'bi-exclamation-octagon', esc(e.mensagem)));
        });
    }
    function abrir(login, nome) { LOGIN = login; NOVO = OPCAO = ''; NOVA = false; $('#f-cli').val(nome || login); fecharSug(); calcular(); }
    function abrirRegistro(id) {
        var s = ++SEQ;
        PF.loading('Abrindo a troca...');
        PF.api('troca.ver', { id: id }).then(function (d) {
            if (s !== SEQ) return;
            LOGIN = d.cliente.login; REG = d.registro.id; NOVO = OPCAO = '';
            $('#f-cli').val(d.cliente.nome);
            mostrar(d);
        }).catch(PF.erro).finally(PF.fimLoading);
    }

    /** segs: {g: fatura, i, f, c: classe, t: texto, a: titulo, b: legenda} */
    function regua(segs, leg) {
        var a = ts(segs[0].i), T = ts(segs[segs.length - 1].f) - a, B = {}, k = [];
        var larg = Math.max(260, $('.pf-wrap').width() - 34) / 100; // px por 1%
        function p(s) { return (ts(s) - a) / T * 100; }
        segs.forEach(function (s) { if (!B[s.g]) { B[s.g] = { i: s.i, f: s.f, a: s.a, b: s.b }; k.push(s.g); } else B[s.g].f = s.f; });
        return '<div class="ab-regua"><div class="ab-barra" role="img" aria-label="Período de cada fatura">' +
            segs.map(function (s) { var w = p(s.f) - p(s.i); return w <= 0 ? '' : '<i class="' + s.c + '" style="left:' + p(s.i).toFixed(2) + '%;width:' + w.toFixed(2) + '%" title="' + esc(s.t) + '">' + (w * larg > s.t.length * 7 + 6 ? '<em>' + esc(s.t) + '</em>' : '') + '</i>'; }).join('') +
            k.slice(1).map(function (g) { return '<s style="left:' + p(B[g].i).toFixed(2) + '%"></s>'; }).join('') + '</div><div class="ab-fat">' +
            k.map(function (g) { var w = p(B[g].f) - p(B[g].i); return w * larg < 62 ? '' : '<div style="left:' + p(B[g].i).toFixed(2) + '%;width:' + w.toFixed(2) + '%"><b>' + B[g].a + '</b><span>' + B[g].b + '</span></div>'; }).join('') +
            '</div><div class="pf-legenda" style="padding:8px 0 0">' + leg.map(function (l) { return '<span><i style="background:' + l[0] + '"></i>' + l[1] + '</span>'; }).join('') + '</div></div>';
    }
    function mesAntes(s) { var t = new Date((ts(s) - 30) * 864e5); return t.toISOString().slice(0, 10); } // so para desenhar
    function topo(c, mensal, sit, nums) {
        return '<div class="ab-topo"><div class="ab-quem"><h2>' + PF.linkCliente(c.uuid, c.nome) + '</h2><p>' + esc(c.login) + ' · plano ' + esc(c.plano) + (mensal ? ', ' + PF.brl(mensal) : '') + ' · vence todo dia ' + c.dia + '</p><p class="ab-sit">' + sit + '</p></div>' +
            nums.map(function (n, i) { return '<div class="ab-n' + (i ? '' : ' ab-prin') + '"><span>' + n[0] + '</span><b>' + n[1] + '</b><small>' + n[2] + '</small></div>'; }).join('') + '</div>';
    }
    function rodape(passos, msg, txt, botoes) {
        return '<div class="ab-duas"><div class="lc-section-panel"><div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-list-check"></i> Faça no MK-AUTH</span></div><ol class="ab-passos">' + passos.map(function (p) {
                return '<li><div>' + p[0] + '</div>' + (p[1] ? '<button type="button" class="lc-btn-outline" data-cp="' + esc(p[1]) + '"><i class="bi bi-clipboard"></i> Copiar observação</button>' : '') + '</li>'; }).join('') +
            '</ol></div><div class="lc-section-panel"><div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-chat-left-text"></i> Mensagem para o cliente</span><button type="button" class="lc-btn-outline ab-mini" id="btn-msg"><i class="bi bi-clipboard"></i> Copiar</button></div><pre class="ab-msg" id="ab-msg">' + esc(msg) + '</pre></div></div>' +
            '<div class="ab-fim">' + (txt ? '<p>' + txt + '</p>' : '') + botoes + '</div>';
    }
    var BTN_PDF = '<button type="button" class="lc-btn-outline" id="btn-pdf"><i class="bi bi-file-earmark-pdf-fill"></i> Gerar PDF</button>';

    function cabRegistro(r) {
        return aviso(r.status === 'diferente' ? 'erro' : 'info', 'bi-journal-check', '<b>' + (r.tipo === 'dispensa' ? 'Diferença dispensada' : 'Registrado') + ' por ' + esc(r.usuario) + ' em ' + PF.dataHora(r.criado_em) + '.</b> ' +
            (r.substituido ? 'Foi refeito depois; este não vale mais.' : (r.tipo === 'dispensa' ? 'Motivo: ' + esc(r.motivo) : selo(r.status)) + (r.motivos.length ? '<br>' + r.motivos.map(esc).join('<br>') : '')) +
            ' <button type="button" class="lc-btn-outline ab-mini" id="btn-refazer">' + (r.tipo === 'troca' ? 'Calcular de novo' : 'Nova troca') + '</button>');
    }

    function telaTroca(d) {
        var c = d.cliente, r = d.registro, L = d.linhas, F = d.opcoes[d.opcao], n = F.length, a = L[0], u = L[n - 1], h = '', dif = Math.round((a.certo - (a.valor || d.mensal)) * 100) / 100, seg = d.seguinte;
        if (r) h += cabRegistro(r);
        else (d.anteriores || []).slice(0, 1).forEach(function (x) {
            h += aviso('', 'bi-journal-check', '<b>Este cliente já tem uma troca registrada</b>, do dia ' + x.de + ' para o dia ' + x.para + ', por ' + esc(x.usuario) + ' em ' + PF.dataHora(x.criado_em) + '. ' + (x.tipo === 'dispensa' ? '<span class="pf-res ok">Dispensada</span>' : selo(x.status)) + ' <button type="button" class="lc-btn-outline ab-mini" data-reg="' + x.id + '">Abrir</button>');
        });
        if (d.vencidas.length) h += aviso('', 'bi-exclamation-triangle', '<b>' + (d.vencidas.length === 1 ? 'Há uma fatura vencida' : 'Há ' + d.vencidas.length + ' faturas vencidas') + ':</b> ' + d.vencidas.map(function (v) { return 'nº ' + v.id + ', de ' + PF.data(v.venc) + ', ' + PF.brl(v.valor); }).join('; ') + '. O que está vencido continua devido e não entra nesta conta. O ideal é receber antes de trocar.');
        if (d.acerto) h += aviso('', 'bi-calculator', '<b>O cliente ficou bloqueado e tem fatura a acertar.</b> Faça primeiro o Acerto de bloqueio. <a class="lc-btn-outline ab-mini" href="acerto.php">Abrir o Acerto</a>');
        if (ts(d.hoje) - ts(d.ate) > 40) h += aviso('', 'bi-clock-history', '<b>A última fatura cobrou só até ' + PF.data(d.ate) + '.</b> A conta inclui todo o tempo desde lá. Confira se não falta gerar algum título.');
        if (d.primeiro_diferente) h += aviso('info', 'bi-info-circle', 'A próxima fatura, de ' + PF.data(a.era) + ', tem um valor próprio, diferente da seguinte (' + PF.brl(a.valor) + '). Ela fica como está, e a troca começa na seguinte.');
        if (d.repetidos) h += aviso('', 'bi-files', 'Há mais de um título em aberto para o mesmo mês. Confira antes de trocar.');

        var S = [{ g: 'p', i: mesAntes(d.ate), f: d.ate, c: 'pg', t: d.pago ? 'já paga' : 'vencida', a: 'última fatura', b: 'até ' + ddmm(d.ate) }];
        F.forEach(function (x, i) {
            var o = { a: PF.brl(L[i].certo), b: 'vence ' + ddmm(L[i].vai) };
            if (x.meses) S.push({ g: i, i: x.ini, f: x.meio, c: 'us', t: meses(x.meses), a: o.a, b: o.b });
            if (x.dias) S.push({ g: i, i: x.meio, f: x.fim, c: 'aj', t: dias(x.dias), a: o.a, b: o.b });
        });
        S.push({ g: 'n', i: u.fim, f: seg.fim, c: 'us', t: '1 mês', a: PF.brl(seg.valor), b: 'vence ' + ddmm(seg.venc) });
        h += '<div class="lc-section-panel pf-painel">' + topo(c, d.mensal, 'Troca do dia <b>' + c.dia + '</b> para o dia <b>' + d.novo + '</b> · cobrado até ' + PF.data(d.ate), [
            ['Próxima fatura', PF.brl(a.certo), 'vence ' + PF.data(a.vai) + ' · ' + tempo(a)],
            n > 1 ? ['Fatura seguinte', PF.brl(u.certo), 'vence ' + PF.data(u.vai) + ' · ' + tempo(u)] : ['Diferença', (dif > 0 ? '+ ' : dif < 0 ? '− ' : '') + PF.brl(Math.abs(dif)), dif > 0 ? 'a mais que a fatura normal' : dif < 0 ? 'a menos que a fatura normal' : 'valor normal'],
            ['Depois disso', PF.brl(seg.valor), 'normal, todo dia ' + d.novo]]) + regua(S, [['#aab1bd', 'Já cobrado'], ['#1d9e75', 'Mês cheio'], ['#d99a00', 'Dias de ajuste']]) + '</div>';

        if (!r) h += '<div class="lc-section-panel pf-painel"><div class="lc-section-header"><span class="lc-section-title" id="tv-op"><i class="bi bi-calendar-check"></i> Quando começa o dia ' + d.novo + '?</span><span class="pf-sub">1 dia = ' + PF.brl(d.mensal) + ' ÷ ' + d.divisor + ' = R$ ' + porDia(d.mensal, d.divisor) + '</span></div><div class="tv-ops" role="radiogroup" aria-labelledby="tv-op">' +
            Object.keys(d.opcoes).map(function (k) {
                var x = d.opcoes[k], p = x[0], s = x[1], v = Math.round((p.valor - (d.opcoes.ja && k !== 'depois' && !s ? L[0].valor || d.mensal : d.mensal)) * 100) / 100;
                return '<label><input type="radio" name="op" value="' + k + '"' + (k === d.opcao ? ' checked' : '') + '><b>' + TITULO[k] + '</b><strong>' + PF.brl(p.valor) + (s ? ' + ' + PF.brl(s.valor) : '') + '</strong><small>' + (s ? 'vencem ' + PF.data(p.venc) + ' e ' + PF.data(s.venc) : 'vence ' + PF.data(p.venc) + ' · ' + tempo(p)) + '</small><small>' +
                    (s ? 'a segunda cobra ' + tempo(s) : v ? '<span class="' + (v > 0 ? 'tv-mais' : 'tv-menos') + '">' + PF.brl(Math.abs(v)) + (v > 0 ? ' a mais' : ' a menos') + '</span> que a fatura normal' : 'valor normal') + '</small></label>';
            }).join('') + '</div></div>';

        h += '<div class="lc-section-panel pf-painel"><div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-receipt"></i> As faturas depois da troca</span></div><div class="lc-table-wrap" style="min-height:0;max-height:none"><table class="lc-table pf-tabela ab-tab"><thead><tr><th scope="col">Título</th><th class="prio-6" scope="col">Vencia em</th><th scope="col">Novo vencimento</th><th class="prio-7" scope="col">Período que ela cobra</th><th class="num prio-6" scope="col">Conta</th><th class="num" scope="col">Valor</th><th scope="col">O que fazer</th></tr></thead><tbody>' +
            L.map(function (l) {
                var t = l.id === null ? ['aviso', 'Gerar'] : l.muda_data && l.muda_valor ? ['aviso', 'Mudar data e valor'] : l.muda_data ? ['info', 'Mudar data'] : l.muda_valor ? ['aviso', 'Mudar valor'] : ['ok', 'Não mexer'];
                return '<tr><td>' + (l.id === null ? '<span class="pf-sub">não gerado</span>' : 'nº ' + l.id) + '</td><td class="prio-6">' + PF.data(l.era) + '</td><td><b class="ab-dt">' + PF.data(l.vai) + '</b></td><td class="prio-7">' + PF.data(l.ini) + ' a ' + PF.data(l.fim) + '</td><td class="num prio-6 pf-sub">' +
                    (l.ajuste ? (l.meses ? (l.meses > 1 ? l.meses + ' × ' : '') + PF.brl(d.mensal) + ' + ' : '') + l.dias + ' × ' + porDia(d.mensal, d.divisor) : 'valor do título') + '</td><td class="num">' + (l.muda_valor && l.valor !== null ? '<s class="tv-de">' + PF.brl(l.valor) + '</s> ' : '') + '<b>' + PF.brl(l.certo) + '</b></td><td><span class="pf-res ' + t[0] + '">' + t[1] + '</span></td></tr>';
            }).join('') + '</tbody></table></div></div>';

        var obs = 'Troca de vencimento do dia ' + c.dia + ' para o dia ' + d.novo, P = [], so = L.filter(function (l) { return l.id !== null && l.muda_data && !l.muda_valor; });
        if (!r) P.push(['Registrar a troca, no botão abaixo, <b>antes de mexer nos títulos</b>.']);
        P.push(['No cadastro do cliente, mudar o vencimento de <b>' + c.dia + '</b> para <b>' + d.novo + '</b>.']);
        L.forEach(function (l) {
            if (!l.muda_valor && !(l.id === null && l.ajuste)) return;
            P.push([(l.id === null ? 'Gerar o título com vencimento <b>' + PF.data(l.vai) + '</b> e ' : 'Mudar o título <b>' + l.id + '</b>: ' + (l.muda_data ? 'vencimento <b>' + PF.data(l.vai) + '</b> e ' : '')) + 'valor <b>' + PF.brl(l.certo) + '</b>.', obs + ': ' + tempo(l)]);
        });
        if (so.length) P.push([so.length === 1 ? 'Mudar só o vencimento do título <b>' + so[0].id + '</b> para <b>' + PF.data(so[0].vai) + '</b>.' : 'Mudar só o vencimento dos outros <b>' + so.length + ' títulos</b>, conforme a tabela.']);
        if (so.length > 1) P.push(['Se preferir excluir os títulos em aberto e gerar de novo com o dia ' + d.novo + ', confira se ' + (n > 1 ? 'as primeiras faturas ficam' : 'a primeira fica') + ' com a data e o valor da tabela.']);
        P.push(['Enviar os boletos novos ao cliente.']);

        var m = 'Olá, ' + c.nome.split(' ')[0] + '! Seu vencimento vai mudar do dia ' + c.dia + ' para o dia ' + d.novo + '.\n\n' + L.slice(0, n).map(function (l) { return '• ' + PF.data(l.vai) + ': ' + PF.brl(l.certo) + (l.ajuste ? ' (' + tempo(l) + (l.meses ? ')' : ' de uso)') : ''); }).join('\n') +
            '\n• ' + PF.data(seg.venc) + (seg.fixo ? ' em diante: ' + PF.brl(seg.valor) + ' por mês' : ': ' + PF.brl(seg.valor)) + (u.dias ? '\n\nO valor diferente é só desta vez, para ajustar os ' + dias(u.dias) + ' entre um vencimento e outro.' : '');
        return h + rodape(P, m, r ? '' : 'Ao registrar, fica salvo quem fez a troca e o valor certo. O sistema confere os títulos e avisa se o valor pago for diferente.', BTN_PDF + (r ? '' : '<button type="button" class="lc-btn-black" id="btn-reg"><i class="bi bi-check2"></i> Registrar troca</button>'));
    }

    function telaFeita(d) {
        var c = d.cliente, f = d.feita, r = d.registro, v = f.alvo, falta = f.dif > 0, D = PF.brl(Math.abs(f.dif)), h = r ? cabRegistro(r) : '', P = [], S;
        h += aviso('erro', 'bi-exclamation-octagon', '<b>O vencimento já mudou do dia ' + f.de + ' para o dia ' + f.para + ', e o valor ficou errado.</b> De ' + PF.data(f.a) + ' a ' + PF.data(f.b) + ' são ' + tempo(f) + ', ou ' + PF.brl(f.certo) + ', e ' + (f.pago ? 'foram cobrados ' : 'o título está com ') + PF.brl(f.cobrado) + '.');
        S = [{ g: 0, i: mesAntes(f.a), f: f.a, c: 'pg', t: 'fatura anterior', a: 'dia ' + f.de, b: 'venceu ' + ddmm(f.venc_a) }];
        if (f.meses) S.push({ g: 1, i: f.a, f: f.meio, c: 'us', t: meses(f.meses), a: PF.brl(f.cobrado), b: (f.pago ? 'venceu ' : 'vence ') + ddmm(f.venc_b) });
        if (f.dias) S.push({ g: 1, i: f.meio, f: f.b, c: falta ? 'bl' : 'aj', t: dias(f.dias) + (falta ? ' sem cobrar' : ''), a: PF.brl(f.cobrado), b: (f.pago ? 'venceu ' : 'vence ') + ddmm(f.venc_b) });
        h += '<div class="lc-section-panel pf-painel">' + topo(c, f.mensal, 'Troca já feita' + (r ? '' : ' · <button type="button" class="lc-btn-outline ab-mini" id="btn-nova">Fazer outra troca</button>'), [
            [falta ? 'Faltou cobrar' : 'Cobrou a mais', D, falta && f.dias ? dias(f.dias) + ' × ' + porDia(f.mensal, d.divisor) : 'diferença'], ['Cobrado', PF.brl(f.cobrado), 'fatura de ' + PF.data(f.venc_b)], ['Certo', PF.brl(f.certo), tempo(f)]]) +
            regua(S, [['#aab1bd', 'Já cobrado']].concat(f.meses ? [['#1d9e75', 'Mês cheio']] : [], [falta ? ['#c0392b', 'Sem cobrança'] : ['#d99a00', 'Dias de uso']])) + '</div>';
        if (r && r.tipo === 'dispensa') return h;
        if (!v) return h + aviso('', 'bi-receipt', 'O cliente não tem fatura em aberto para receber o ajuste. Gere a próxima e volte aqui.');
        P.push(['Combinar com o cliente ' + (falta ? 'a cobrança' : 'o desconto') + ' de ' + D + '.']);
        if (!r) P.push(['Registrar, no botão abaixo.']);
        P.push(['Mudar o título <b>' + v.id + '</b> (vence ' + PF.data(v.venc) + ') de ' + PF.brl(v.valor) + ' para <b>' + PF.brl(v.certo) + '</b>.', 'Ajuste da troca de vencimento do dia ' + f.de + ' para o dia ' + f.para]);
        P.push(['Enviar o boleto novo ao cliente.']);
        var m = 'Olá, ' + c.nome.split(' ')[0] + '! Seu vencimento mudou do dia ' + f.de + ' para o dia ' + f.para + ', e ' + (falta ? 'parte do uso entre as duas faturas ficou sem cobrança.' : 'a fatura de ' + PF.data(f.venc_b) + ' cobrou mais do que devia.') +
            '\n\nO ajuste entra na fatura de ' + PF.data(v.venc) + ':\n• Valor da fatura: ' + PF.brl(v.valor) + '\n• ' + (falta ? 'Diferença' : 'Desconto') + ': ' + D + '\n\nTotal: ' + PF.brl(v.certo) + '\nDepois disso, volta ao valor normal.';
        return h + rodape(P, m, r ? '' : 'Ao registrar, fica salvo quem fez a correção, e o sistema avisa se o valor pago for diferente.', (!r && INI && INI.pode_dispensar ? '<button type="button" class="lc-btn-outline" id="btn-disp">Dispensar</button>' : '') + BTN_PDF + (r ? '' : '<button type="button" class="lc-btn-black" id="btn-dif"><i class="bi bi-check2"></i> Registrar ' + (falta ? 'cobrança' : 'desconto') + '</button>'));
    }

    function mostrar(d) {
        ATUAL = d;
        var r = d.registro, feita = r ? r.tipo !== 'troca' : !!d.feita && !NOVA, h;
        $('#ab-inicio').hide();
        if (!r && !feita && d.impedido) {
            h = d.impedido === 'bloqueado'
                ? aviso('erro', 'bi-lock', '<b>' + esc(d.cliente.nome) + ' está bloqueado' + (d.desde ? ' desde ' + PF.data(d.desde) : '') + '.</b> Faça primeiro o Acerto de bloqueio e libere o acesso. Depois, volte aqui para trocar o vencimento. <a class="lc-btn-outline ab-mini" href="acerto.php">Abrir o Acerto</a>')
                : aviso('erro', 'bi-exclamation-octagon', '<b>' + esc(d.cliente.nome) + '</b> ' + IMPEDIDO[d.impedido]);
        } else h = feita ? telaFeita(d) : telaTroca(d);
        var escolhe = !r && !feita && !d.impedido;
        if (escolhe) {
            NOVO = d.novo; OPCAO = d.opcao;
            $('#tv-dias').html(d.dias.concat(d.dias.indexOf(d.cliente.dia) < 0 ? [d.cliente.dia] : []).sort(function (a, b) { return a - b; }).map(function (x) {
                var at = x === d.cliente.dia;
                return '<button type="button" data-d="' + x + '" aria-pressed="' + (x === d.novo) + '"' + (at ? ' disabled' : '') + '>Dia ' + x + (at ? ' (atual)' : '') + '</button>';
            }).join(''));
        }
        $('#tv-gdia').toggle(escolhe);
        $('#ab-res').html(h);
    }

    function gravar(acao, dados, ok) {
        PF.loading('Gravando...');
        return PF.api(acao, dados, 'POST').then(function (d) { SEQ++; REG = d.registro.id; mostrar(d); window.scrollTo(0, 0); PF.toast('ok', ok[0], ok[1]); }).catch(PF.erro).finally(PF.fimLoading);
    }
    function registrar() {
        var d = ATUAL, F = d.linhas.slice(0, d.opcoes[d.opcao].length);
        PF.confirmar({ titulo: 'Registrar troca', msg: 'Mudar ' + d.cliente.nome + ' do dia ' + d.cliente.dia + ' para o dia ' + d.novo + '? ' + F.map(function (l) { return PF.data(l.vai) + ': ' + PF.brl(l.certo); }).join(' e ') + '.', sub: 'Fica salvo no seu nome. O cadastro e os títulos continuam como estão: altere no MK-AUTH.', textoOk: 'Registrar' })
            .then(function (s) { if (s) gravar('troca.registrar', params(), ['Troca registrada.', 'Agora altere o cadastro e os títulos no MK-AUTH.']); });
    }
    function registrarDif() {
        var v = ATUAL.feita.alvo;
        PF.confirmar({ titulo: 'Registrar correção', msg: 'Mudar a fatura de ' + PF.data(v.venc) + ' de ' + PF.brl(v.valor) + ' para ' + PF.brl(v.certo) + '?', sub: 'Fica salvo no seu nome. O título continua como está: altere no MK-AUTH.', textoOk: 'Registrar' })
            .then(function (s) { if (s) gravar('troca.resolver', { login: LOGIN }, ['Correção registrada.', 'Agora altere o título no MK-AUTH.']); });
    }
    function pdf() {
        var q = REG ? { id: REG } : params();
        if (!REG && ATUAL.feita && !NOVA) q = { login: LOGIN, feita: 1 };
        if (!window.open('troca_pdf.php?' + $.param(q), '_blank')) PF.toast('avis', 'O navegador bloqueou a nova aba.', 'Libere os pop-ups desta página.');
    }
    function voltar() {
        SEQ++; LOGIN = ATUAL = REG = null; NOVO = OPCAO = ''; NOVA = false;
        $('#ab-res').empty(); $('#tv-gdia').hide(); $('#ab-inicio').show();
        carregarInicio();
    }

    $(function () {
        carregarInicio();
        fecharSug = PF.buscaCliente(abrir, function () { if (LOGIN) voltar(); });
        $('#btn-limpar').on('click', function () { $('#f-cli').val(''); fecharSug(); voltar(); });
        $('#tv-dias').on('click', 'button', function () { NOVO = +$(this).attr('data-d'); OPCAO = ''; calcular(); });
        $('#ab-inicio').on('click keydown', 'tr[tabindex]', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter') return;
            if ($(this).attr('data-reg')) abrirRegistro($(this).attr('data-reg')); else abrir($(this).attr('data-login'), $(this).find('b').first().text());
        });
        $('#disp-ok').on('click', function () {
            var m = $.trim($('#disp-mot').val());
            if (m.length < 5) { PF.toast('avis', 'Escreva o motivo da dispensa.'); return; }
            PF.fecharModal('modal-disp');
            gravar('troca.resolver', { login: LOGIN, dispensar: 1, motivo: m }, ['Diferença dispensada.', '']);
        });
        $('#ab-res').on('change', '[name=op]', function () { OPCAO = this.value; calcular(); }).on('click', 'button', function () {
            var $b = $(this);
            if ($b.attr('data-cp')) PF.copiar($b.attr('data-cp'));
            else if ($b.attr('data-reg')) abrirRegistro($b.attr('data-reg'));
            else if (this.id === 'btn-msg') PF.copiar($('#ab-msg').text());
            else if (this.id === 'btn-nova' || this.id === 'btn-refazer') { NOVA = true; NOVO = OPCAO = ''; calcular(); }
            else if (this.id === 'btn-pdf') pdf();
            else if (this.id === 'btn-reg') registrar();
            else if (this.id === 'btn-dif') registrarDif();
            else if (this.id === 'btn-disp') { $('#disp-mot').val(''); PF.abrirModal('modal-disp'); $('#disp-mot').trigger('focus'); }
        });
    });
})();
</script>
<?php endif; ?>
</body>
</html>
