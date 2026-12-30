<?php
/**
 * painel_financeiro :: auditoria de boletos — consultas da tela e parecer.
 *
 * Le os casos que o AudProcessa gravou. Na lista, os meses do mesmo cliente com o mesmo tipo, o
 * mesmo usuario e o mesmo parecer viram UMA linha: um desconto de 20 meses e uma decisao so.
 */
final class AudBoleto
{
    public const NIVEIS = ['alta', 'rev', 'ok', 'todos'];
    public const STATUS = ['justificado', 'apuracao', 'irregular'];

    /** Nivel que vale: o que uma pessoa justificou sai das pendencias. */
    private const EF = "IF(c.nivel <> 'ok' AND c.parecer = 'justificado', 'ok', c.nivel)";
    private const GRUPO = "c.login, c.tipo, c.usuario, c.nivel, IFNULL(c.parecer, '')";
    private const CHAVE = "CONCAT_WS('|', c.login, c.tipo, c.usuario, c.nivel, IFNULL(c.parecer, ''))";

    /** Filtros da tela, validados. */
    public static function filtros(array $e): array
    {
        $data = fn($v) => trim((string) $v) === '' ? null : Validar::data($v);
        return [
            'base'    => Validar::umDe($e['base'] ?? '', ['exclusao', 'vencimento'], 'exclusao'),
            'de'      => $data($e['de'] ?? ''),
            'ate'     => $data($e['ate'] ?? ''),
            'busca'   => Validar::texto($e['busca'] ?? '', 60),
            'usuario' => Validar::texto($e['usuario'] ?? '', 64),
            'tipo'    => Validar::umDe($e['tipo'] ?? '', array_merge([''], array_keys(AudProcessa::TIPOS)), ''),
        ];
    }

    /** @return array{0:string,1:array} WHERE e parametros. Os "nao gerados" tem bloco proprio. */
    private static function onde(array $f): array
    {
        $w = ["c.tipo <> 'nao_gerado'"];
        $p = [];
        $col = $f['base'] === 'vencimento' ? 'c.vencimento' : 'c.excluido_em';
        if ($f['de'] !== null) {
            $w[] = "$col >= ?";
            $p[] = $f['de'];
        }
        if ($f['ate'] !== null) {
            $w[] = "$col < ? + INTERVAL 1 DAY";
            $p[] = $f['ate'];
        }
        if ($f['usuario'] !== '') {
            $w[] = 'c.usuario = ?';
            $p[] = $f['usuario'];
        }
        if ($f['tipo'] !== '') {
            $w[] = 'c.tipo = ?';
            $p[] = $f['tipo'];
        }
        if ($f['busca'] !== '') {
            $like = '%' . addcslashes($f['busca'], '%_\\') . '%';
            $cond = '(c.nome LIKE ? OR c.login LIKE ?';
            array_push($p, $like, $like);
            if (ctype_digit($f['busca']) && strlen($f['busca']) <= 10) {
                $t = Db::um("SELECT login, DATE_FORMAT(datavenc, '%Y-%m') AS mes FROM sis_lanc WHERE id = ?", [(int) $f['busca']]);
                if ($t !== null) {
                    $cond .= ' OR (c.login = ? AND c.mes = ?)';
                    array_push($p, $t['login'], $t['mes']);
                }
            }
            $w[] = $cond . ')';
        }
        return ['WHERE ' . implode(' AND ', $w), $p];
    }

    public static function estado(): array
    {
        $tipos = [];
        foreach (AudProcessa::TIPOS as $k => [$n, $d]) {
            if (!in_array($k, ['nao_gerado', 'restaurado'], true)) {
                $tipos[] = ['id' => $k, 'nome' => $d];
            }
        }
        return [
            'disponivel' => Db::tabelaExiste('sis_ativ'),
            'processado' => Config::get('aud_versao') !== '',
            'desde'      => AudProcessa::desde(),
            'lido_em'    => Config::get('aud_lido_em') ?: null,
            'hoje'       => Calendario::hoje(),
            'usuarios'   => array_column(Db::todos("SELECT DISTINCT usuario FROM tab_pfin_aud_caso WHERE usuario <> '' ORDER BY usuario"), 'usuario'),
            'tipos'      => $tipos,
            'regras'     => ['pontos' => AudProcessa::PONTOS, 'alta' => AudProcessa::PONTOS_ALTA,
                             'horas' => Config::int('aud_horas_uso'), 'dif' => Config::int('aud_dif_menor'),
                             'dias_bloq' => Config::int('aud_dias_bloqueio')],
        ];
    }

    public static function resumo(array $f): array
    {
        [$w, $p] = self::onde($f);
        $ef = self::EF;
        $ch = self::CHAVE;
        $soma = "COUNT(DISTINCT IF($ef = 'alta', $ch, NULL)) AS alta, COUNT(DISTINCT IF($ef = 'rev', $ch, NULL)) AS rev,
                 SUM(c.titulos) AS titulos, SUM(IF($ef <> 'ok', c.risco, 0)) AS risco";
        $t = Db::um("SELECT $soma, COUNT(DISTINCT c.login) AS clientes, SUM(IF(c.nivel = 'ok', c.titulos, 0)) AS titulos_ok,
                            SUM($ef = 'alta') AS meses_alta, SUM($ef = 'rev') AS meses_rev, SUM(IF($ef = 'alta', c.risco, 0)) AS risco_alta
                       FROM tab_pfin_aud_caso c $w", $p);
        $num = fn(array $r) => array_map(fn($v) => is_numeric($v) ? $v + 0 : ($v ?? 0), $r);
        $meses = Db::todos("SELECT DATE_FORMAT(c.excluido_em, '%Y-%m') AS mes, $soma FROM tab_pfin_aud_caso c $w
                             AND c.excluido_em IS NOT NULL GROUP BY 1 ORDER BY 1 DESC LIMIT 18", $p);
        $ops = Db::todos("SELECT c.usuario, $soma, SUM(IF(c.sem_motivo = 1, c.titulos, 0)) AS sem_motivo
                            FROM tab_pfin_aud_caso c $w GROUP BY c.usuario ORDER BY titulos DESC LIMIT 50", $p);
        return [
            'total'    => $num($t),
            'meses'    => array_reverse(array_map(fn($r) => ['mes' => $r['mes']] + $num(array_diff_key($r, ['mes' => 1])), $meses)),
            'usuarios' => array_map(fn($r) => ['usuario' => $r['usuario']] + $num(array_diff_key($r, ['usuario' => 1])), $ops),
            'nao_gerados' => self::naoGerados($f),
        ];
    }

    /** Clientes ativos que usaram a internet num mes sem titulo nenhum. */
    private static function naoGerados(array $f): array
    {
        $p = [];
        $w = '';
        foreach (['de' => '>=', 'ate' => '<='] as $k => $op) {
            if ($f[$k] !== null) {
                $w .= " AND c.vencimento $op ?";
                $p[] = $f[$k];
            }
        }
        if ($f['busca'] !== '') {
            $like = '%' . addcslashes($f['busca'], '%_\\') . '%';
            $w .= ' AND (c.nome LIKE ? OR c.login LIKE ?)';
            array_push($p, $like, $like);
        }
        return array_map([self::class, 'linha'], Db::todos(
            "SELECT c.*, 1 AS meses, c.mes AS mes_de, c.mes AS mes_ate, c.risco AS total FROM tab_pfin_aud_caso c
              WHERE c.tipo = 'nao_gerado' AND IFNULL(c.parecer, '') <> 'justificado' $w ORDER BY c.mes DESC, c.nome LIMIT 200", $p));
    }

    public static function lista(array $f, string $nivel, int $pagina): array
    {
        [$w, $p] = self::onde($f);
        $ef = self::EF;
        $conta = ['alta' => 0, 'rev' => 0, 'ok' => 0];
        foreach (Db::todos("SELECT n, COUNT(*) AS q FROM (SELECT $ef AS n FROM tab_pfin_aud_caso c $w GROUP BY " . self::GRUPO . ') x GROUP BY n', $p) as $r) {
            $conta[$r['n']] = (int) $r['q'];
        }
        $conta['todos'] = array_sum($conta);
        if ($nivel !== 'todos') {
            $w .= " AND $ef = ?";
            $p[] = $nivel;
        }
        $por = Config::int('linhas_por_pagina');
        $off = ($pagina - 1) * $por;
        $grupos = Db::todos(
            "SELECT SUBSTRING_INDEX(GROUP_CONCAT(c.id ORDER BY c.pontos DESC, c.mes DESC), ',', 1) AS id, COUNT(*) AS meses,
                    MIN(c.mes) AS mes_de, MAX(c.mes) AS mes_ate, SUM(IF(c.nivel = 'ok', c.valor, c.risco)) AS total,
                    MAX(c.excluido_em) AS ultima, MAX(c.pontos) AS mp
               FROM tab_pfin_aud_caso c $w GROUP BY " . self::GRUPO . "
              ORDER BY MIN(FIELD($ef, 'alta', 'rev', 'ok')), mp DESC, ultima DESC, id DESC LIMIT $por OFFSET $off", $p);
        $casos = [];
        if ($grupos) {
            $ids = array_map('intval', array_column($grupos, 'id'));
            foreach (Db::todos('SELECT * FROM tab_pfin_aud_caso WHERE id IN (' . implode(',', $ids) . ')') as $c) {
                $casos[(int) $c['id']] = $c;
            }
        }
        $linhas = [];
        foreach ($grupos as $g) {
            if (isset($casos[(int) $g['id']])) {
                $linhas[] = self::linha(['meses' => $g['meses'], 'mes_de' => $g['mes_de'], 'mes_ate' => $g['mes_ate'],
                                         'total' => $g['total'], 'excluido_em' => $g['ultima']] + $casos[(int) $g['id']]);
            }
        }
        return ['contagem' => $conta, 'pagina' => $pagina, 'por_pagina' => $por, 'total' => $conta[$nivel], 'linhas' => $linhas];
    }

    private static function linha(array $c): array
    {
        $cob = json_decode((string) $c['detalhe'], true)['c'] ?? [];
        return [
            'id' => (int) $c['id'], 'login' => $c['login'], 'nome' => $c['nome'], 'uuid' => $c['uuid'], 'ativo' => (bool) $c['ativo'],
            'nivel' => $c['nivel'], 'tipo' => $c['tipo'], 'tipo_nome' => AudProcessa::TIPOS[$c['tipo']][1] ?? $c['tipo'],
            'pontos' => (int) $c['pontos'], 'mes' => $c['mes'], 'mes_de' => $c['mes_de'], 'mes_ate' => $c['mes_ate'], 'meses' => (int) $c['meses'],
            'valor' => (float) $c['valor'], 'coberto' => (float) $c['coberto'], 'total' => (float) $c['total'],
            'coberto_por' => $cob[0]['id'] ?? null, 'horas' => $c['horas'] === null ? null : (int) $c['horas'],
            'dias_bloq' => (int) $c['dias_bloq'], 'usuario' => $c['usuario'], 'excluido_em' => $c['excluido_em'], 'parecer' => $c['parecer'],
            'apos_vencer' => (bool) $c['apos_vencer'], 'estornado' => (bool) $c['estornado'], 'sem_motivo' => (bool) $c['sem_motivo'],
        ];
    }

    // ------------------------------------------------------------------ um caso

    /** Todos os meses da mesma linha da lista. */
    private static function grupo(int $id): array
    {
        $c = Db::um('SELECT * FROM tab_pfin_aud_caso WHERE id = ?', [$id]);
        if ($c === null) {
            throw new PfErro('PF-AUD-001', [], null, 404);
        }
        // "nao gerado" e mostrado mes a mes; os demais, agrupados como na lista
        $extra = $c['tipo'] === 'nao_gerado' ? ' AND id = ' . (int) $c['id'] : '';
        $g = Db::todos("SELECT * FROM tab_pfin_aud_caso WHERE login = ? AND tipo = ? AND usuario = ? AND nivel = ? AND IFNULL(parecer, '') = ? $extra ORDER BY mes",
            [$c['login'], $c['tipo'], $c['usuario'], $c['nivel'], (string) $c['parecer']]);
        return [$c, $g];
    }

    public static function caso(int $id): array
    {
        [$c, $g] = self::grupo($id);
        $meses = array_column($g, 'mes');
        $ids = array_map('intval', array_column($g, 'id'));
        // o parecer recorrente pertence a outro caso do cliente: entra pelo proprio id
        $hist = Db::todos('SELECT MIN(id) AS id, status, texto, recorrente, usuario, criado_em, COUNT(*) AS meses FROM tab_pfin_aud_parecer
                            WHERE caso_id IN (' . implode(',', $ids) . ') OR id = ' . (int) $c['parecer_id'] . '
                            GROUP BY criado_em, usuario, status, texto, recorrente ORDER BY id DESC LIMIT 20');
        return [
            'linha'   => self::linha(['meses' => count($g), 'mes_de' => $meses[0], 'mes_ate' => $meses[count($meses) - 1],
                                      'total' => array_sum(array_column($g, $c['nivel'] === 'ok' ? 'valor' : 'risco'))] + $c),
            'gb'      => $c['gb'] === null ? null : (float) $c['gb'],
            'vizinho_pago' => (bool) $c['vizinho_pago'],
            'detalhe' => json_decode((string) $c['detalhe'], true) ?: ['t' => [], 'c' => []],
            'faixa'   => self::faixa($c, $meses),
            'pareceres' => $hist,
        ];
    }

    /** 18 meses de cobranca do cliente, com o mes do caso perto do fim. */
    private static function faixa(array $c, array $foco): array
    {
        $ini = (new DateTimeImmutable($c['mes'] . '-01'))->modify('-12 month');
        $fim = $ini->modify('+18 month');
        $por = [];
        foreach (Db::todos("SELECT DATE_FORMAT(datavenc, '%Y-%m') AS mes, SUM(deltitulo = 0) AS val, SUM(deltitulo = 0 AND status = 'pago') AS pg,
                                   SUM(deltitulo = 0 AND status <> 'pago' AND datavenc < ?) AS ven
                              FROM sis_lanc WHERE login = ? AND datavenc >= ? AND datavenc < ? AND tipo IN " . Calendario::sqlTiposReceita() . ' GROUP BY 1',
                 [Calendario::hoje(), $c['login'], $ini->format('Y-m-d'), $fim->format('Y-m-d')]) as $r) {
            $por[$r['mes']] = (int) $r['val'] === 0 ? 'excluido' : ((int) $r['ven'] > 0 ? 'vencido' : ((int) $r['pg'] === (int) $r['val'] ? 'pago' : 'aberto'));
        }
        // sem caso = excluido antes do inicio do log: nao da para acusar nem para justificar
        $caso = [];
        foreach (Db::todos('SELECT mes, ' . self::EF . " = 'ok' AS ok FROM tab_pfin_aud_caso c WHERE login = ?", [$c['login']]) as $r) {
            $caso[$r['mes']] = (int) $r['ok'] ? 'justificado' : 'excluido';
        }
        $meses = [];
        for ($m = $ini; $m < $fim; $m = $m->modify('+1 month')) {
            $meses[] = $m->format('Y-m');
        }
        $bloq = AudProcessa::diasBloqueados($c['login'], $meses);
        $saida = [];
        foreach ($meses as $k) {
            $s = $por[$k] ?? 'nenhum';
            $saida[] = ['mes' => $k, 'estado' => $s === 'excluido' ? ($caso[$k] ?? 'semlog') : $s, 'foco' => in_array($k, $foco, true), 'bloq' => $bloq[$k]];
        }
        return $saida;
    }

    /** Registra o parecer em todos os meses da linha. */
    public static function parecer(int $id, string $status, string $texto, bool $recorrente, string $usuario): array
    {
        [$c, $g] = self::grupo($id);
        if ($c['nivel'] === 'ok') {
            throw new PfErro('PF-AUD-002', [], null, 409);
        }
        $recorrente = $recorrente && $c['tipo'] === 'menor' && $status === 'justificado';
        $min = $recorrente ? min(array_map('floatval', array_column($g, 'coberto'))) : null;
        Db::transacao(function () use ($g, $status, $texto, $recorrente, $min, $usuario) {
            $agora = (string) Db::valor('SELECT NOW()');
            foreach ($g as $x) {
                Db::exec('INSERT INTO tab_pfin_aud_parecer (caso_id, login, tipo, status, texto, recorrente, valor_min, usuario, criado_em)
                          VALUES (?,?,?,?,?,?,?,?,?)',
                    [$x['id'], $x['login'], $x['tipo'], $status, $texto, (int) $recorrente, $min, substr($usuario, 0, 60), $agora]);
            }
            AudProcessa::aplicarPareceres();
        });
        Auditoria::registrar('aud_parecer', 'aud_caso', (int) $c['id'], ['parecer' => $c['parecer']],
            ['parecer' => $status, 'texto' => $texto, 'recorrente' => $recorrente, 'cliente' => $c['login'],
             'meses' => array_column($g, 'mes'), 'excluido_por' => $c['usuario']]);
        return ['meses' => count($g), 'recorrente' => $recorrente];
    }

    /** Alerta da Visao Geral. Fora do cache de alertas: so quem tem o papel recebe. */
    public static function alerta(): ?array
    {
        if (!Db::tabelaExiste('tab_pfin_aud_caso')) {
            return null;
        }
        $r = Db::um('SELECT COUNT(DISTINCT ' . self::CHAVE . ") AS n, SUM(c.risco) AS v FROM tab_pfin_aud_caso c WHERE c.nivel = 'alta' AND c.parecer IS NULL");
        if ((int) $r['n'] === 0) {
            return null;
        }
        return ['id' => 'auditoria', 'nivel' => 'erro', 'titulo' => 'Boleto excluído e cliente sem cobrança',
                'texto' => 'Suspeitas sem parecer: o cliente usou a internet, o boleto foi excluído e nenhum outro cobre o mês. R$ '
                         . number_format((float) $r['v'], 2, ',', '.') . ' em risco.', 'qtd' => (int) $r['n']];
    }
}
