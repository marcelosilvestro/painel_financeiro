<?php
require_once __DIR__ . '/config.php';
$pf_pagina = 'auditoria';
$pf_perm_pagina = 'auditoria';
include('nav/header.php');
?>
<body data-ext="<?= pf_h($ext_mk) ?>">
<?php include('../../topo.php'); ?>

<div class="container-fluid px-3 py-0 pf-wrap">
<?php include('nav/abas.php'); ?>
<?php if (!$pf_bloqueado): ?>

    <div class="pf-aviso" id="au-aviso" style="display:none"><i class="bi bi-hourglass-split"></i><div id="au-aviso-txt"></div></div>

    <form class="pf-filtros" role="search" onsubmit="return false">
        <div class="lc-filter-group">
            <label class="lc-filter-label" for="f-base">Filtrar pela data</label>
            <select class="lc-input-date" id="f-base"><option value="exclusao">da exclusão</option><option value="vencimento">do vencimento</option></select>
        </div>
        <div class="lc-filter-group"><label class="lc-filter-label" for="f-de">De</label><input type="date" class="lc-input-date" id="f-de"></div>
        <div class="lc-filter-group"><label class="lc-filter-label" for="f-ate">Até</label><input type="date" class="lc-input-date" id="f-ate"></div>
        <div class="lc-filter-group">
            <label class="lc-filter-label" for="f-busca">Cliente ou nº do título</label>
            <input type="search" class="lc-input-date" id="f-busca" maxlength="60" placeholder="Todos" style="width:210px" autocomplete="off">
        </div>
        <div class="lc-filter-group"><label class="lc-filter-label" for="f-usuario">Quem excluiu</label><select class="lc-input-date" id="f-usuario"><option value="">Todos</option></select></div>
        <div class="lc-filter-group"><label class="lc-filter-label" for="f-tipo">Classificação</label><select class="lc-input-date" id="f-tipo"><option value="">Todas</option></select></div>
        <div class="pf-selo"><span id="au-lido"></span><button type="button" class="lc-btn-outline" id="btn-limpar">Limpar</button></div>
    </form>

    <div class="pf-kpis" id="au-kpis"></div>

    <div class="pf-au-topo">
        <div class="lc-section-panel">
            <div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-bar-chart"></i> Casos por mês da exclusão <span class="pf-pergunta">clique para filtrar</span></span></div>
            <div class="pf-au-barras" id="au-barras"></div>
            <div class="pf-au-eixo" id="au-eixo" aria-hidden="true"></div>
            <div class="pf-legenda"><span><i style="background:#c0392b"></i>Suspeita</span><span><i style="background:#e0a100"></i>A revisar</span></div>
        </div>
        <div class="lc-section-panel">
            <div class="lc-section-header"><span class="lc-section-title"><i class="bi bi-person-badge"></i> Por atendente <span class="pf-pergunta">clique para filtrar</span></span></div>
            <div class="lc-table-wrap" style="min-height:0">
                <table class="lc-table pf-tabela pf-au-tab">
                    <thead><tr><th scope="col">Usuário</th><th class="num" scope="col">Títulos excluídos</th><th class="num" scope="col">Suspeitas</th>
                        <th class="num" scope="col">A revisar</th><th class="num" scope="col">Valor em risco</th><th class="num prio-6" scope="col">Sem motivo</th></tr></thead>
                    <tbody id="au-usuarios"></tbody>
                </table>
            </div>
            <div class="pf-nota" style="padding-top:8px">"Sem motivo": no campo de motivo consta só um login ou um número, em vez de uma explicação.</div>
        </div>
    </div>

    <div class="lc-section-panel pf-painel">
        <div class="lc-section-header" style="flex-wrap:wrap">
            <span class="lc-section-title"><i class="bi bi-list-check"></i> Casos</span>
            <div class="pf-au-abas" id="au-niveis"></div>
        </div>
        <div class="lc-table-wrap" style="max-height:none;min-height:0">
            <table class="lc-table pf-tabela pf-au-tab">
                <thead><tr><th scope="col">Risco</th><th scope="col">Cliente</th><th scope="col">Mês cobrado</th><th scope="col">O que aconteceu</th><th class="num" scope="col">Valor</th>
                    <th class="prio-6" scope="col">Excluído por</th><th class="prio-7" scope="col">Quando</th><th class="prio-8" scope="col">Parecer</th></tr></thead>
                <tbody id="au-linhas"><tr><td colspan="8" class="lc-loading">Carregando...</td></tr></tbody>
            </table>
        </div>
        <div class="pf-paginacao" id="au-pag"></div>
    </div>

    <div class="lc-section-panel pf-painel">
        <div class="lc-section-header">
            <span class="lc-section-title"><i class="bi bi-file-earmark-plus"></i> Geração <span class="pf-pergunta">cliente ativo, usando a internet, sem nenhum título gerado no mês</span></span>
            <span class="lc-badge-count" id="au-ng-conta">–</span>
        </div>
        <div id="au-ng"></div>
    </div>

    <details class="lc-section-panel pf-painel">
        <summary class="lc-section-header"><span class="lc-section-title"><i class="bi bi-sliders"></i> Como o sistema decide</span><i class="bi bi-chevron-down"></i></summary>
        <div class="pf-au-regras" id="au-regras"></div>
    </details>

<?php endif; ?>
</div>

<?php include('../../baixo.php'); ?>
<?php include('nav/comum.php'); ?>

<?php if (!$pf_bloqueado): ?>
<div class="lc-overlay" id="modal-caso">
    <div class="lc-modal-box pf-au-modal" role="dialog" aria-modal="true" aria-labelledby="mc-titulo">
        <div class="lc-modal-header lc-modal-header-dark">
            <span class="lc-modal-title" id="mc-titulo"></span>
            <button type="button" class="lc-modal-close" id="mc-x" aria-label="Fechar" onclick="PF.fecharModal('modal-caso')">&times;</button>
        </div>
        <div class="lc-modal-body" id="mc-corpo"></div>
        <div class="lc-modal-footer" id="mc-rodape">
            <button type="button" class="lc-btn-cancel" data-parecer="apuracao">Em apuração</button>
            <button type="button" class="lc-btn-confirm" data-parecer="justificado">Justificar</button>
            <button type="button" class="lc-btn-confirm danger" data-parecer="irregular">Confirmar irregularidade</button>
        </div>
    </div>
</div>

<script src="../../menu.js<?= $ext_mk ?>"></script>
<script>
(function () {
    var EST = null, NIVEL = 'alta', PAGINA = 1, ATUAL = null, SEQ = 0, NG = [];
    var COR = { alta: '#c0392b', rev: '#e0a100', ok: '#9aa3b2' };
    var ROT = { alta: 'Suspeita', rev: 'A revisar', ok: 'Justificada' };
    var PAR = { justificado: ['ok', 'Justificado'], apuracao: ['aviso', 'Em apuração'], irregular: ['erro', 'Irregular'] };
    var esc = PF.esc;

    function mesAno(m) { return m.slice(5) + '/' + m.slice(0, 4); }
    function plural(n, um, varios) { return PF.num(n) + ' ' + (n === 1 ? um : varios); }
    function filtros() {
        return { base: $('#f-base').val(), de: $('#f-de').val(), ate: $('#f-ate').val(), busca: $.trim($('#f-busca').val()),
                 usuario: $('#f-usuario').val(), tipo: $('#f-tipo').val() };
    }
    function selo(p, nivel) {
        if (p && PAR[p]) return '<span class="pf-res ' + PAR[p][0] + '">' + PAR[p][1] + '</span>';
        return nivel === 'ok' ? '<span class="pf-sub">automático</span>' : '<span class="pf-res nao_testavel">Pendente</span>';
    }

    // ------------------------------------------------------------------ resumo
    function renderResumo(d) {
        var t = d.total;
        function kpi(ico, rot, val, sub, cor) {
            return '<div class="pf-kpi"><div class="pf-kpi-rotulo"><i class="bi ' + ico + '"></i> ' + rot + '</div><div class="pf-kpi-valor"' +
                   (cor ? ' style="color:' + cor + '"' : '') + '>' + val + '</div><div class="pf-kpi-sub">' + sub + '</div></div>';
        }
        $('#au-kpis').html(
            kpi('bi-trash3', 'Títulos excluídos', PF.num(t.titulos), plural(t.clientes, 'cliente', 'clientes')) +
            kpi('bi-check2-circle', 'Justificados sozinhos', t.titulos ? PF.pct(100 * t.titulos_ok / t.titulos) : '—', plural(t.titulos_ok, 'título', 'títulos') + ' fora da sua lista') +
            kpi('bi-shield-exclamation', 'Suspeitas', PF.num(t.alta), plural(t.meses_alta, 'mês', 'meses') + ' sem cobrança · ' + PF.brl(t.risco_alta), t.alta ? '#c0392b' : '') +
            kpi('bi-eye', 'A revisar', PF.num(t.rev), plural(t.meses_rev, 'mês cobrado', 'meses cobrados') + ' a menos ou sem cobrança') +
            kpi('bi-currency-dollar', 'Valor em risco', PF.brl(t.risco), 'suspeitas mais a revisar'));

        var mx = Math.max.apply(null, [1].concat(d.meses.map(function (m) { return m.alta + m.rev; })));
        $('#au-barras').html(d.meses.map(function (m) {
            var tx = mesAno(m.mes) + ': ' + m.alta + ' suspeita(s), ' + m.rev + ' a revisar, ' + m.titulos + ' título(s) excluído(s)';
            return '<button type="button" data-mes="' + esc(m.mes) + '" title="' + tx + '" aria-label="' + tx + '"><b>' + (m.alta + m.rev || '') + '</b>' +
                   (m.alta ? '<i style="height:' + (m.alta / mx * 108) + 'px;background:#c0392b"></i>' : '') +
                   (m.rev ? '<i style="height:' + (m.rev / mx * 108) + 'px;background:#e0a100"></i>' : '') + '</button>';
        }).join('') || '<div class="lc-empty" style="width:100%">Nenhuma exclusão no período.</div>');
        $('#au-eixo').html(d.meses.map(function (m) { return '<span>' + m.mes.slice(5) + '/' + m.mes.slice(2, 4) + '</span>'; }).join(''));

        var sel = $('#f-usuario').val();
        $('#au-usuarios').html(d.usuarios.map(function (u) {
            return '<tr class="pf-au-clic' + (sel === u.usuario ? ' sel' : '') + '" tabindex="0" data-usuario="' + esc(u.usuario) + '"><td><b>' + esc(u.usuario) + '</b></td><td class="num">' + PF.num(u.titulos) +
                   '</td><td class="num"><b' + (u.alta ? ' style="color:#c0392b"' : '') + '>' + PF.num(u.alta) + '</b></td><td class="num">' + PF.num(u.rev) + '</td><td class="num">' + PF.brl(u.risco) +
                   '</td><td class="num prio-6">' + PF.pct(u.titulos ? 100 * u.sem_motivo / u.titulos : null, 0) + '</td></tr>';
        }).join('') || '<tr><td colspan="6" class="lc-empty">Nenhuma exclusão no período.</td></tr>');

        NG = d.nao_gerados;
        $('#au-ng-conta').text(NG.length);
        $('#au-ng').html(!NG.length ? '<div class="pf-tudo-certo"><i class="bi bi-check-circle"></i> Nenhum caso no período filtrado.</div>' :
            '<div class="lc-table-wrap" style="min-height:0"><table class="lc-table pf-tabela pf-au-tab"><thead><tr><th>Cliente</th><th>Mês</th><th class="num">Uso no período</th><th class="num">Valor esperado</th><th>Parecer</th></tr></thead><tbody>' +
            NG.map(function (l) {
                return '<tr class="pf-au-clic" tabindex="0" data-id="' + l.id + '"><td><b>' + esc(l.nome) + '</b> <span class="pf-sub">' + esc(l.login) + '</span></td><td>' + mesAno(l.mes) + '</td><td class="num">' +
                       PF.num(l.horas) + ' h</td><td class="num">' + PF.brl(l.valor) + '</td><td>' + selo(l.parecer, 'rev') + '</td></tr>';
            }).join('') + '</tbody></table></div>');
    }

    // ------------------------------------------------------------------ lista
    function sinais(l) {
        var s = [];
        if (l.nivel === 'ok') {
            if (l.coberto_por) s.push('coberto pelo título ' + l.coberto_por + ' (' + PF.brl(l.coberto) + ')');
            if (l.tipo === 'bloqueado') s.push('bloqueado por ' + plural(l.dias_bloq, 'dia', 'dias'));
        } else {
            if (l.tipo === 'menor') s.push('de ' + PF.brl(l.valor) + ' para ' + PF.brl(l.coberto));
            if (l.horas !== null && l.tipo !== 'futuro') s.push('uso de ' + PF.num(l.horas) + ' h');
            if (l.dias_bloq) s.push('bloqueado por ' + plural(l.dias_bloq, 'dia', 'dias'));
            if (l.apos_vencer) s.push('excluído após vencer');
            if (l.estornado) s.push('baixa estornada');
            if (l.sem_motivo) s.push('sem motivo');
        }
        return s.join(' · ');
    }

    function renderLista(d) {
        $('#au-niveis').html([['alta', 'Suspeitas'], ['rev', 'A revisar'], ['ok', 'Justificadas'], ['todos', 'Todas']].map(function (n) {
            return '<button type="button" data-nivel="' + n[0] + '" aria-pressed="' + (n[0] === NIVEL) + '">' + n[1] + ' (' + PF.num(d.contagem[n[0]]) + ')</button>';
        }).join(''));
        $('#au-linhas').html(d.linhas.map(function (l) {
            return '<tr class="pf-au-clic" tabindex="0" data-id="' + l.id + '"><td>' +
                (l.nivel === 'ok' ? '<span class="pf-res ok">ok</span>' : '<span class="pf-au-risco"><span><i style="width:' + l.pontos + '%;background:' + COR[l.nivel] + '"></i></span>' + l.pontos + '</span>') +
                '</td><td><b>' + esc(l.nome) + '</b>' + (l.ativo ? '' : '<span class="pf-tag desat">desativado</span>') + '<br><span class="pf-sub">' + esc(l.login) + '</span></td><td>' +
                (l.meses > 1 ? mesAno(l.mes_de) + ' a ' + mesAno(l.mes_ate) + '<br><span class="pf-sub">' + l.meses + ' meses</span>' : mesAno(l.mes)) +
                '</td><td class="pf-quebra">' + esc(l.tipo_nome) + '<br><span class="pf-sub">' + esc(sinais(l)) + '</span></td><td class="num"><b>' + PF.brl(l.total) + '</b></td><td class="prio-6">' +
                esc(l.usuario) + '</td><td class="prio-7">' + PF.dataHora(l.excluido_em) + '</td><td class="prio-8">' + selo(l.parecer, l.nivel) + '</td></tr>';
        }).join('') || '<tr><td colspan="8" class="lc-empty">Nenhum caso com esses filtros.</td></tr>');
        PF.paginacao($('#au-pag'), d.pagina, d.por_pagina, d.total, function (p) { PAGINA = p; carregarLista(); });
    }

    function carregarLista() {
        var s = ++SEQ, f = filtros();
        f.nivel = NIVEL;
        f.pagina = PAGINA;
        PF.api('aud.lista', f).then(function (d) { if (s === SEQ) renderLista(d); })
            .catch(function (e) { $('#au-linhas').html('<tr><td colspan="8" class="lc-empty">' + esc(e.mensagem) + '</td></tr>'); });
    }
    var SEQR = 0;
    function carregar() {
        var s = ++SEQR;
        PF.api('aud.resumo', filtros()).then(function (d) { if (s === SEQR) renderResumo(d); }).catch(PF.erro);
        carregarLista();
    }

    // ------------------------------------------------------------------ caso
    function frase(l, i) {
        var m = mesAno(l.mes), h = PF.num(l.horas);
        switch (l.tipo) {
            case 'sem_cobranca': return l.nome + ' ficou sem cobrança em ' + m + ', ' + (l.horas === null ? 'e não há registro de conexão do período' : 'usou a internet por ' + h + ' horas no período') + ', e nenhum outro título cobre o mês.';
            case 'perdao': return l.nome + ' ficou ' + plural(l.dias_bloq, 'dia bloqueado', 'dias bloqueados') + ' e a dívida de ' + m + ' foi excluída. Confira se foi perdoada ou se foi paga no balcão.';
            case 'reativado': return l.nome + ' ficou desativado por ' + (i ? (i.sabido ? '' : 'mais de ') + plural(i.dias, 'dia', 'dias') : 'um bom tempo') + ' e a dívida de ' + m + ' foi apagada na volta. Confira se foi perdoada ou se foi paga no balcão.';
            case 'menor': return (l.meses > 1 ? 'Os títulos de ' + l.meses + ' meses foram trocados' : 'O título de ' + m + ' foi trocado') + ' por valor menor. Diferença: ' + PF.brl(l.total) + '.';
            case 'cancel_div': return l.nome + ' usou a internet no período, foi desativado depois do vencimento, e a dívida foi excluída.';
            case 'futuro': return l.nome + ' está ativo e ficou sem título ' + (l.meses > 1 ? 'em ' + l.meses + ' meses futuros.' : 'em ' + m + '.');
            case 'cli_apagado': return 'O título foi excluído e o cadastro do cliente também.';
            case 'nao_gerado': return l.nome + ' usou a internet por ' + h + ' horas e nenhum título foi gerado para ' + m + '.';
            case 'bloqueado': return 'Exclusão justificada: o cliente estava bloqueado em quase todo o período cobrado em ' + m + '.';
        }
        return 'Exclusão justificada: ' + l.tipo_nome.toLowerCase() + '.';
    }

    function evidencias(d) {
        var l = d.linha, P = EST.regras.pontos, li = [];
        function ad(sim, texto, pts) {
            li.push('<li class="' + (sim ? '' : 'nao') + '"><i class="bi ' + (sim ? 'bi-check-circle-fill' : 'bi-circle') + '" aria-hidden="true"></i><span>' + texto + '</span>' + (sim && pts ? '<b>+' + pts + '</b>' : '') + '</li>');
        }
        var pt = l.tipo === 'sem_cobranca', uso = l.horas === null ? 'Sem registro de conexão do período' : 'Usou por ' + PF.num(l.horas) + ' h sem bloqueio (' + PF.num(d.gb) + ' GB)';
        if (pt) ad(true, 'Mês sem cobrança', P.base);
        else if (l.tipo !== 'nao_gerado') ad(true, l.coberto_por ? 'Outro título cobre o mês' : 'Nenhum outro título no mês');
        ad(pt ? l.horas !== null && l.horas >= EST.regras.horas : l.horas > 0, uso, pt ? P.uso : 0);
        ad(l.dias_bloq > 0, l.dias_bloq ? 'Bloqueado por ' + plural(l.dias_bloq, 'dia', 'dias') + ' antes da exclusão' : 'Menos de 1 dia bloqueado antes da exclusão');
        if (d.detalhe.i) ad(true, 'Desativado por ' + (d.detalhe.i.sabido ? '' : 'mais de ') + plural(d.detalhe.i.dias, 'dia', 'dias'));
        if (l.tipo !== 'nao_gerado') {
            ad(l.apos_vencer, 'Excluído no vencimento ou depois', pt ? P.apos : 0);
            ad(l.estornado, 'Baixa estornada até 2 dias antes', pt ? P.estorno : 0);
            ad(l.sem_motivo, 'Motivo não informado', pt ? P.motivo : 0);
            ad(d.vizinho_pago, 'Pagou um mês vizinho', pt ? P.vizinho : 0);
        }
        return li.join('');
    }

    function historico(d) {
        var x = [];
        d.detalhe.t.forEach(function (t) {
            if (t.gerado) x.push([t.gerado, '', 'Título ' + t.id + ' gerado por ' + (t.por || 'não informado'), PF.brl(t.valor) + ', vence em ' + PF.data(t.venc)]);
            if (t.estorno) x.push([t.estorno, 'r', 'Baixa do título ' + t.id + ' estornada', 'por ' + t.estorno_por]);
            x.push([t.excluido, 'r', 'Título ' + t.id + ' excluído por ' + t.usuario, 'motivo: ' + (t.motivo ? '"' + t.motivo + '"' : 'vazio') + (t.ip ? ', IP ' + t.ip : '')]);
        });
        (d.detalhe.b || []).forEach(function (b) {
            x.push([b.de, 'b', 'Cliente bloqueado', b.ate ? 'liberado em ' + PF.dataHora(b.ate) : 'segue bloqueado']);
        });
        if (d.detalhe.i) {
            if (d.detalhe.i.sabido) x.push([d.detalhe.i.de, 'b', 'Cliente desativado', '']);
            x.push([d.detalhe.i.ate, 'b', 'Cliente reativado', d.detalhe.i.sabido ? '' : 'desativado antes do início do log']);
        }
        if (d.detalhe.t.length) x.push([d.detalhe.t[d.detalhe.t.length - 1].venc, '', 'Vencimento', '']);
        d.detalhe.c.forEach(function (c) { x.push([c.venc, 'g', 'Título ' + c.id + ' cobre o mês', PF.brl(c.valor) + ', ' + c.status]); });
        x.sort(function (a, b) { return a[0] < b[0] ? -1 : (a[0] > b[0] ? 1 : 0); });
        return x.map(function (i) {
            return '<li class="' + i[1] + '">' + esc(i[2]) + '<small>' + (i[0].length > 10 ? PF.dataHora(i[0]) : PF.data(i[0])) + (i[3] ? ' · ' + esc(i[3]) : '') + '</small></li>';
        }).join('') || '<li>Nenhum título gerado neste mês.</li>';
    }

    function abrirCaso(id) {
        PF.loading('Abrindo o caso...');
        PF.api('aud.caso', { id: id }).then(function (d) {
            var l = d.linha, E = { pago: ['mp', 'bi-check-lg', 'Pago'], vencido: ['mv', 'bi-clock', 'Vencido'], aberto: ['ma', 'bi-circle', 'Em aberto'],
                excluido: ['mx', 'bi-x-lg', 'Excluído, sem cobertura'], justificado: ['mj', 'bi-x-lg', 'Excluído com justificativa'], semlog: ['ml', 'bi-x-lg', 'Excluído antes do início do log'], nenhum: ['mn', 'bi-dash', 'Sem título'] };
            ATUAL = l;
            $('#mc-titulo').text(l.nome + ' · ' + ROT[l.nivel] + (l.nivel === 'ok' ? '' : ' · ' + l.pontos + ' pontos'));
            $('#mc-corpo').html(
                '<p class="pf-au-frase">' + esc(frase(l, d.detalhe.i)) + '</p>' +
                '<div class="pf-au-bloco"><h4>Cobrança mês a mês <span class="pf-sub">' + PF.linkCliente(l.uuid, 'abrir cadastro') + '</span></h4><div class="pf-au-faixa">' + d.faixa.map(function (f) {
                    var e = E[f.estado], b = f.bloq ? '<span title="' + plural(f.bloq, 'dia bloqueado', 'dias bloqueados') + '"><b class="bi bi-lock-fill"></b>' + f.bloq + 'd</span>' : '';
                    return '<div class="' + (f.foco ? 'foco' : '') + '" title="' + mesAno(f.mes) + ': ' + e[2] + '"><i class="' + e[0] + ' bi ' + e[1] + '"></i>' + f.mes.slice(5) + '/' + f.mes.slice(2, 4) + b + '</div>';
                }).join('') + '</div><div class="pf-legenda" style="padding:8px 0 0">' + Object.keys(E).map(function (k) { return '<span><i class="' + E[k][0] + '"></i>' + E[k][2] + '</span>'; }).join('') +
                '<span><b class="bi bi-lock-fill" style="color:#a5670a"></b>Dias bloqueado</span></div></div>' +
                '<div class="pf-au-duas"><div class="pf-au-bloco"><h4>' + (l.tipo === 'sem_cobranca' ? 'De onde vêm os pontos' : 'O que foi verificado') + '</h4><ul class="pf-au-ev">' + evidencias(d) + '</ul></div>' +
                '<div class="pf-au-bloco"><h4>Histórico' + (l.meses > 1 ? ' de ' + mesAno(l.mes) : '') + '</h4><ul class="pf-au-tl">' + historico(d) + '</ul></div></div>' +
                (d.pareceres.length ? '<div class="pf-au-bloco"><h4>Pareceres registrados</h4>' + d.pareceres.map(function (p) {
                    return '<div class="pf-au-par">' + selo(p.status) + ' <b>' + esc(p.usuario) + '</b> em ' + PF.dataHora(p.criado_em) + (+p.recorrente ? ' · vale para os próximos meses' : '') + '<br>' + esc(p.texto) + '</div>';
                }).join('') + '</div>' : '') +
                (l.nivel === 'ok' ? '' : '<label class="lc-label" for="mc-texto">Parecer' + (l.meses > 1 ? ' (vale para os ' + l.meses + ' meses)' : '') + '</label><textarea class="lc-input" id="mc-texto" rows="2" maxlength="500" placeholder="Ex.: dívida perdoada no acordo de retorno"></textarea>' +
                    (l.tipo === 'menor' ? '<label class="pf-chk" style="margin-top:8px"><input type="checkbox" id="mc-recorrente" checked> Desconto combinado: justificar também os próximos meses, enquanto o valor não baixar</label>' : '')));
            $('#mc-rodape').toggle(l.nivel !== 'ok');
            PF.abrirModal('modal-caso');
            $('#mc-x').trigger('focus');
        }).catch(PF.erro).finally(PF.fimLoading);
    }

    function registrar(status) {
        var texto = $.trim($('#mc-texto').val());
        if (!texto) { $('#mc-texto').trigger('focus'); PF.toast('avis', 'Escreva o parecer antes de registrar.'); return; }
        PF.loading('Gravando...');
        PF.api('aud.parecer', { id: ATUAL.id, status: status, texto: texto, recorrente: $('#mc-recorrente').is(':checked') ? 1 : 0 }, 'POST').then(function (r) {
            PF.fecharModal('modal-caso');
            PF.toast('ok', 'Parecer registrado.', r.recorrente && status === 'justificado' ? 'Vale também para os próximos meses deste cliente.' : '');
            carregar();
        }).catch(PF.erro).finally(PF.fimLoading);
    }

    // ------------------------------------------------------------------ montagem
    function regras(r) {
        var P = r.pontos;
        function b(t, x) { return '<div><h4>' + t + '</h4><ul>' + x.map(function (i) { return '<li>' + i + '</li>'; }).join('') + '</ul></div>'; }
        $('#au-regras').html(
            b('Justificada: sai da lista sozinha', ['outro título cobre o mês (até ' + PF.brl(r.dif) + ' mais barato)', 'troca de plano, desconto ou dias de uso', 'cliente cancelado antes do vencimento',
                '<b>cliente bloqueado em quase todo o período</b> (menos de ' + r.horas + ' h de uso)', 'valor somado na fatura seguinte', 'pacote de meses já cobrado', 'cliente isento ou sem conexão no período', 'mês antigo gerado pelo robô e apagado']) +
            b('A revisar: precisa de explicação', ['<b>dívida perdoada depois de ' + r.dias_bloq + ' dias ou mais de bloqueio</b>', '<b>dívida apagada quando o cliente voltou, depois de 30 dias ou mais desativado</b>', 'título trocado por valor menor sem mudança no cadastro', 'dívida apagada no cancelamento, com uso no período',
                'mês futuro sem cobrança de cliente ativo', 'mês sem cobrança com menos de ' + r.alta + ' pontos']) +
            b('Suspeita: ' + r.alta + ' pontos ou mais', ['mês sem cobrança e cliente usou: ' + P.base, 'uso de ' + r.horas + ' h ou mais, sem contar o tempo bloqueado: +' + P.uso, 'excluído no vencimento ou depois: +' + P.apos,
                'baixa estornada até 2 dias antes: +' + P.estorno, 'motivo não informado: +' + P.motivo, 'pagou um mês vizinho: +' + P.vizinho]));
    }

    function mudou() { PAGINA = 1; carregar(); }
    function padrao() {
        $('#f-base').val('exclusao'); $('#f-de').val(EST.desde || ''); $('#f-ate').val(EST.hoje); $('#f-busca, #f-usuario, #f-tipo').val(''); NIVEL = 'alta';
    }
    function clicavel(sel, alvo, fn) {
        $(sel).on('click keydown', alvo, function (ev) {
            if (ev.type === 'keydown' && ev.key !== 'Enter') return;
            if (ev.type === 'keydown' && this.tagName === 'BUTTON') return;
            fn($(this));
        });
    }

    $(function () {
        PF.api('aud.estado').then(function (e) {
            EST = e;
            e.usuarios.forEach(function (u) { $('#f-usuario').append($('<option>').val(u).text(u)); });
            e.tipos.forEach(function (t) { $('#f-tipo').append($('<option>').val(t.id).text(t.nome)); });
            regras(e.regras);
            if (e.lido_em) $('#au-lido').text('Log lido em ' + PF.dataHora(e.lido_em));
            if (!e.disponivel || !e.processado || !e.desde) {
                $('#au-aviso-txt').html(!e.disponivel ? '<b>Este MK-AUTH não tem o log de atividades.</b> Sem ele não dá para saber quem excluiu um título.'
                    : (!e.processado ? '<b>A auditoria ainda não foi processada.</b> Ela roda na próxima madrugada, ou agora em Configurações › Processar agora.' : '<b>Nenhuma exclusão no log do MK-AUTH.</b>'));
                $('#au-aviso').show();
            }
            padrao();
            carregar();
        }).catch(PF.erro);

        $('#f-base, #f-de, #f-ate, #f-usuario').on('change', mudou);
        $('#f-tipo').on('change', function () { if ($(this).val()) NIVEL = 'todos'; mudou(); });
        var tm = null;
        $('#f-busca').on('input', function () {
            clearTimeout(tm);
            tm = setTimeout(function () { NIVEL = $.trim($('#f-busca').val()) ? 'todos' : 'alta'; mudou(); }, 350);
        });
        $('#btn-limpar').on('click', function () { if (EST) { padrao(); mudou(); } });
        clicavel('#au-barras', '[data-mes]', function ($b) {
            var m = $b.attr('data-mes'), p = m.split('-');
            $('#f-base').val('exclusao'); $('#f-de').val(m + '-01'); $('#f-ate').val(m + '-' + ('0' + new Date(+p[0], +p[1], 0).getDate()).slice(-2));
            NIVEL = 'todos'; mudou();
        });
        clicavel('#au-usuarios', '[data-usuario]', function ($t) { var u = $t.attr('data-usuario'); $('#f-usuario').val($('#f-usuario').val() === u ? '' : u); mudou(); });
        clicavel('#au-niveis', '[data-nivel]', function ($b) { NIVEL = $b.attr('data-nivel'); PAGINA = 1; carregarLista(); });
        clicavel('#au-linhas', '[data-id]', function ($t) { abrirCaso($t.attr('data-id')); });
        clicavel('#au-ng', '[data-id]', function ($t) { abrirCaso($t.attr('data-id')); });
        $('#mc-rodape').on('click', '[data-parecer]', function () { registrar($(this).attr('data-parecer')); });
        $(document).on('keydown', function (ev) { if (ev.key === 'Escape') PF.fecharModal('modal-caso'); });
    });
})();
</script>
<?php endif; ?>
</body>
</html>
