<?php
/**
 * painel_financeiro :: troca do dia de vencimento — quanto vale a proxima fatura.
 *
 * Entre o fim do que ja foi cobrado e o primeiro vencimento no dia novo cabem meses cheios (contados
 * no dia antigo) e dias que sobram. Vale meses x mensalidade + dias x mensalidade / 30, a mesma conta
 * do "40 dias de uso" que o provedor ja fazia a mao: 10/03 a 20/04 = 1 mes + 10 dias.
 *
 * SOMENTE LEITURA em sis_lanc e sis_cliente: a tela diz o que fazer, e o atendente faz no MK-AUTH.
 * O MK-AUTH nao mexe nos titulos ja gerados quando o dia muda no cadastro; so os proximos saem com ele.
 */
final class Troca
{
    public const OPCOES = ['ja', 'pular', 'depois'];
    /** Trocas ja feitas: ate quantos dias atras procurar. */
    private const JANELA = 180;
    /** Diferenca menor que isso (R$) e arredondamento, nao erro. */
    private const MIN_DIFERENCA = 5.0;
    /** O vencimento gravado pula fim de semana e feriado: ate tantos dias depois do dia do cliente. */
    private const FOLGA = 4;
    /** Observacao de titulo que ja teve o valor ajustado a mao ou por um acerto. */
    private const OBS_AJUSTE = '/\bdias?\b|troca|ajuste|bloque|descont/iu';

    public static function disponivel(): bool
    {
        return Db::tabelaExiste('tab_pfin_troca') && Acerto::disponivel();
    }

    // ------------------------------------------------------------------ a conta

    /** Meses cheios (no dia $dia) desde $ini e os dias que sobram ate $fim. */
    public static function conta(string $ini, string $fim, int $dia, float $mensal): array
    {
        $m = 0;
        while (($c = Acerto::noMes(substr($ini, 0, 7), $m + 1, $dia)) <= $fim) {
            $m++;
        }
        $meio = $m ? Acerto::noMes(substr($ini, 0, 7), $m, $dia) : $ini;
        $r = Acerto::dias($meio, $fim);
        return ['ini' => $ini, 'meio' => $meio, 'fim' => $fim, 'meses' => $m, 'dias' => $r,
                'valor' => round($m * $mensal + min($mensal, round($mensal / Acerto::DIVISOR * $r, 2)), 2)];
    }

    /** Primeiro dia $dia do mes depois de $data. */
    private static function proximo(string $data, int $dia): string
    {
        $a = Acerto::noMes(substr($data, 0, 7), 0, $dia);
        return $a > $data ? $a : Acerto::noMes(substr($data, 0, 7), 1, $dia);
    }

    /** As formas de comecar o dia novo. $segunda: mensalidade da fatura seguinte, se houver reajuste. @return array<string,array> codigo => faturas */
    public static function opcoes(string $ate, string $hoje, int $dia, int $novo, float $mensal, bool $soDepois, ?float $segunda = null): array
    {
        $a = self::proximo(max($ate, $hoje), $novo);
        $velha = self::proximo($ate, $dia);
        $s = [];
        if ($velha > $hoje) {
            $s['depois'] = [self::conta($ate, $velha, $dia, $mensal), self::conta($velha, self::proximo($velha, $novo), $dia, $segunda ?? $mensal)];
        }
        if ($soDepois && $s) {
            return $s;
        }
        $um = self::conta($ate, $a, $dia, $mensal);
        $r = ['ja' => [$um]];
        if ($um['meses'] === 0) {
            $r['pular'] = [self::conta($ate, self::proximo($a, $novo), $dia, $mensal)];
        }
        return $r + $s;
    }

    public static function calcular(string $login, ?int $novo, ?string $opcao): array
    {
        $cli = self::cliente($login);
        $hoje = Calendario::hoje();
        $dia = (int) $cli['venc'];
        $dias = Parametros::diasVencimento();
        $outros = array_values(array_diff($dias, [$dia]));
        $r = [
            'cliente' => self::ficha($cli), 'hoje' => $hoje, 'divisor' => Acerto::DIVISOR, 'dias' => $dias, 'novo' => null,
            'impedido' => null, 'desde' => null, 'ate' => null, 'pago' => true, 'vencidas' => [], 'mensal' => null, 'opcoes' => [], 'opcao' => null,
            'linhas' => [], 'primeiro_diferente' => false, 'acerto' => false, 'repetidos' => 0, 'feita' => self::feita($cli['login']), 'registro' => null,
        ];
        if ($cli['cli_ativado'] !== 's' || $cli['bloqueado'] === 'sim') {
            $r['impedido'] = $cli['cli_ativado'] !== 's' ? 'desativado' : 'bloqueado';
            $r['desde'] = substr((string) ($cli['cli_ativado'] !== 's' ? $cli['data_desativacao'] : $cli['data_bloq']), 0, 10) ?: null;
            return $r;
        }
        if ($dia < 1 || $dia > 31 || !in_array(strtolower((string) $cli['mesref']), ['ant', ''], true)) {
            $r['impedido'] = 'cadastro';
            return $r;
        }
        if (!$outros) {
            $r['impedido'] = 'dias';
            return $r;
        }
        $novo = $novo ?? $outros[0];
        if (!in_array($novo, $outros, true)) {
            throw new PfErro('PF-TRO-001');
        }

        // ate onde ja foi cobrado: a ultima fatura vencida, ou paga adiantada
        $ate = null;
        $abertos = [];
        foreach (self::titulos($cli['login'], Acerto::mais($hoje, -400)) as $t) {
            $t['fim'] = self::nominal($t['venc'], [$dia, ...$dias]) ?? $t['venc'];
            if ($t['status'] === 'pago' || $t['venc'] <= $hoje) {
                if ($ate === null || $t['fim'] >= $ate) {
                    $ate = $t['fim'];
                    $r['pago'] = $t['status'] === 'pago';
                }
                if ($t['status'] !== 'pago') {
                    $r['vencidas'][] = ['id' => $t['id'], 'venc' => $t['venc'], 'valor' => $t['valor']];
                }
            } else {
                $abertos[] = $t;
            }
        }
        if ($ate === null) {
            $r['impedido'] = 'sem_fatura';
            return $r;
        }
        $vistos = [];
        foreach ($abertos as $k => $t) {
            if ($t['fim'] <= $ate || isset($vistos[$t['fim']])) {
                $r['repetidos'] += isset($vistos[$t['fim']]) ? 1 : 0;
                unset($abertos[$k]);
            }
            $vistos[$t['fim']] = true;
        }
        $abertos = array_values($abertos);
        // cada fatura vale o que esta no titulo dela: num reajuste, as primeiras seguem no preco antigo
        $v1 = $abertos[0]['valor'] ?? (float) $r['cliente']['plano_valor'];
        $v2 = $abertos[1]['valor'] ?? $v1;
        if ($v1 <= 0 || $v2 <= 0) {
            $r['impedido'] = 'cadastro';
            return $r;
        }
        // proporcional ou com acrescimo: essa fatura ja tem uma conta propria, a troca vem depois dela
        $dif = isset($abertos[1]) && $abertos[0]['fim'] === self::proximo($ate, $dia) && abs($v1 - $v2) >= 0.01
            && (preg_match(self::OBS_AJUSTE, $abertos[0]['obs']) === 1 || abs($v1 - $v2) > 0.15 * $v2);
        $ops = self::opcoes($ate, $hoje, $dia, $novo, $v1, $dif, $v2);
        $opcao = $opcao !== null && isset($ops[$opcao]) ? $opcao : (string) array_key_first($ops);

        $fat = $ops[$opcao];
        $mensal = count($fat) > 1 ? $v2 : $v1;
        $depois = array_column(array_slice($abertos, count($fat)), 'valor');
        $u = $fat[count($fat) - 1]['fim'];
        $n = max(count($abertos), count($fat));
        for ($i = count($fat); $i < $n; $i++) {
            $p = self::proximo($u, $novo);
            $fat[] = ['ini' => $u, 'meio' => $p, 'fim' => $p, 'meses' => 1, 'dias' => 0, 'valor' => null];
            $u = $p;
        }
        $grav = self::gravados($hoje, self::proximo($u, $novo));
        foreach ($fat as $i => $f) {
            $t = $abertos[$i] ?? null;
            $vai = self::gravado($f['fim'], $grav);
            if ($opcao === 'depois' && $i === 0 && $t !== null) {
                $vai = $t['venc'];
            }
            $certo = $f['valor'] ?? $t['valor'] ?? $mensal;
            $r['linhas'][] = ['id' => $t['id'] ?? null, 'era' => $t['venc'] ?? null, 'vai' => $vai, 'ini' => $f['ini'], 'fim' => $f['fim'],
                'meses' => $f['meses'], 'dias' => $f['dias'], 'valor' => $t['valor'] ?? null, 'certo' => $certo,
                'ajuste' => $f['dias'] > 0, 'muda_data' => $t === null || $t['venc'] !== $vai,
                'muda_valor' => $t === null ? $f['dias'] > 0 : abs($t['valor'] - $certo) >= 0.01];
        }
        foreach ($ops as $k => $fs) {
            $ops[$k] = array_map(fn($f) => $f + ['venc' => self::gravado($f['fim'], $grav)], $fs);
        }
        if (isset($ops['depois'], $abertos[0]) && $abertos[0]['fim'] === $ops['depois'][0]['fim']) {
            $ops['depois'][0]['venc'] = $abertos[0]['venc'];
        }
        $seg = self::proximo($ops[$opcao][count($ops[$opcao]) - 1]['fim'], $novo);
        $r['acerto'] = (bool) array_filter(Acerto::calcular($cli['login'], null, false)['linhas'], fn($l) => $l['acao'] !== 'receber');
        return ['novo' => $novo, 'ate' => $ate, 'mensal' => round($mensal, 2), 'opcoes' => $ops, 'opcao' => $opcao, 'primeiro_diferente' => $dif,
                'seguinte' => ['fim' => $seg, 'venc' => self::gravado($seg, $grav), 'valor' => $depois[0] ?? round($mensal, 2), 'fixo' => count(array_unique($depois)) < 2]] + $r;
    }

    // ------------------------------------------------------------------ trocas ja feitas

    /** Trocas dos ultimos meses em que o valor cobrado nao fecha com os dias. */
    public static function erradas(): array
    {
        $s = array_values(self::detectar(null));
        usort($s, fn($a, $b) => strcmp($b['b'], $a['b']) ?: strcmp($a['nome'], $b['nome']));
        return $s;
    }

    public static function feita(string $login): ?array
    {
        return array_values(self::detectar($login))[0] ?? null;
    }

    /**
     * Troca = o cliente vencia num dia do provedor em pelo menos dois titulos seguidos e, dali em
     * diante, todos vencem no dia do cadastro. Um titulo isolado remarcado a mao nao e troca.
     */
    private static function detectar(?string $login): array
    {
        $hoje = Calendario::hoje();
        $dias = Parametros::diasVencimento();
        $p = [Acerto::mais($hoje, -self::JANELA - 100)];
        $por = [];
        foreach (Db::todos("SELECT l.id, l.login, DATE(l.datavenc) AS venc, l.status, CAST(REPLACE(l.valor, ',', '.') AS DECIMAL(12,2)) AS valor, LEFT(l.obs, 255) AS obs,
                                   c.nome, c.uuid_cliente, c.venc AS dia
                              FROM sis_lanc l JOIN sis_cliente c ON c.login = l.login
                             WHERE c.cli_ativado = 's' AND c.bloqueado <> 'sim' AND IFNULL(c.mesref, 'ant') IN ('ant', '') AND l.deltitulo = 0 AND l.tipo = 'mensalidade' AND l.datavenc >= ?"
                             . ($login !== null ? ' AND c.login = ?' : '') . ' ORDER BY l.login, l.datavenc, l.id', $login !== null ? [...$p, $login] : $p) as $t) {
            $por[$t['login']][] = $t;
        }
        $vistas = [];
        foreach (Db::todos("SELECT t.ref_titulo, x.titulo FROM tab_pfin_troca t LEFT JOIN tab_pfin_troca_titulo x ON x.troca_id = t.id WHERE t.substituido_por IS NULL") as $v) {
            $vistas[(int) $v['ref_titulo']] = $vistas[(int) $v['titulo']] = true;
        }
        $saida = [];
        foreach ($por as $l => $ts) {
            $dia = (int) $ts[0]['dia'];
            $i = null;
            foreach ($ts as $k => $t) {
                $ts[$k]['fim'] = self::nominal($t['venc'], [$dia]);
                if ($ts[$k]['fim'] === null) {
                    $i = $k;
                }
            }
            if ($i === null || $i < 1 || !isset($ts[$i + 1])) {
                continue;
            }
            $a = self::nominal($ts[$i]['venc'], $dias);
            $z = self::nominal($ts[$i - 1]['venc'], $dias);
            $b = $ts[$i + 1];
            if ($a === null || $z === null || substr($a, 8) !== substr($z, 8) || $b['venc'] < Acerto::mais($hoje, -self::JANELA) || isset($vistas[(int) $b['id']])) {
                continue;
            }
            $de = (int) substr($a, 8);
            $depois = array_slice($ts, $i + 2);
            // a diferenca pode ter ido nas faturas seguintes
            $cobrado = (float) $b['valor'];
            foreach (array_slice($depois, 0, 2) as $k => $t) {
                if (isset($depois[$k + 1]) && preg_match(self::OBS_AJUSTE, (string) $t['obs']) === 1) {
                    $cobrado += (float) $t['valor'] - (float) $depois[$k + 1]['valor'];
                }
            }
            // plano ou preco pode ter mudado junto: vale a mensalidade, de antes ou de depois, que mais explica
            $c = $dif = $mensal = null;
            foreach (array_unique([(float) ($depois[0]['valor'] ?? $b['valor']), (float) $ts[$i]['valor']]) as $v) {
                $x = self::conta($a, $b['fim'], $de, $v);
                if ($dif === null || abs(round($x['valor'] - $cobrado, 2)) < abs($dif)) {
                    [$c, $dif, $mensal] = [$x, round($x['valor'] - $cobrado, 2), $v];
                }
            }
            if (abs($dif) < self::MIN_DIFERENCA || $c['meses'] > 2 || self::parado($l, $a, $b['fim'])) {
                continue;
            }
            $alvo = $b['status'] !== 'pago' ? $b : (array_values(array_filter($depois, fn($t) => $t['status'] !== 'pago'))[0] ?? null);
            $saida[$l] = ['login' => $l, 'nome' => (string) $b['nome'], 'uuid' => $b['uuid_cliente'], 'de' => $de, 'para' => $dia, 'a' => $a, 'b' => $b['fim'], 'meio' => $c['meio'],
                'venc_a' => $ts[$i]['venc'], 'venc_b' => $b['venc'], 'titulo' => (int) $b['id'], 'pago' => $b['status'] === 'pago', 'meses' => $c['meses'], 'dias' => $c['dias'],
                'mensal' => round($mensal, 2), 'cobrado' => round($cobrado, 2), 'certo' => $c['valor'], 'dif' => $dif,
                'alvo' => $alvo === null ? null : ['id' => (int) $alvo['id'], 'venc' => $alvo['venc'], 'valor' => (float) $alvo['valor'], 'certo' => max(0.0, round((float) $alvo['valor'] + $dif, 2))]];
        }
        return $saida;
    }

    /** Ficou sem acesso entre as duas faturas: a conta e do Acerto de bloqueio, nao daqui. */
    private static function parado(string $login, string $a, string $b): bool
    {
        $s = 0;
        foreach (AudProcessa::semAcesso($login) as [$i, $f]) {
            $s += max(0, min($f, strtotime($b)) - max($i, strtotime($a)));
        }
        return $s >= Config::int('acerto_dias_min') * 86400;
    }

    // ------------------------------------------------------------------ registro

    public static function registrar(string $login, int $novo, string $opcao, string $usuario): array
    {
        $c = self::calcular($login, $novo, $opcao);
        if ($c['impedido'] !== null || $c['opcao'] !== $opcao) {
            throw new PfErro('PF-TRO-002', [], null, 409);
        }
        $aj = array_values(array_filter($c['linhas'], fn($l) => $l['ajuste']))[0] ?? null;
        $fat = $c['opcoes'][$opcao];
        return self::gravar('troca', $c, [
            'de' => $c['cliente']['dia'], 'para' => $c['novo'], 'ini' => $c['ate'], 'fim' => $fat[count($fat) - 1]['fim'], 'ref' => null,
            'certo' => $aj['certo'] ?? $c['mensal'], 'dif' => 0.0, 'motivo' => ''], $c['linhas'], $usuario);
    }

    /** Troca ja feita com valor errado: cobrar (ou devolver) na fatura em aberto, ou dispensar. */
    public static function resolver(string $login, bool $dispensar, string $motivo, string $usuario): array
    {
        $cli = self::cliente($login);
        $f = self::feita($cli['login']);
        if ($f === null || (!$dispensar && $f['alvo'] === null)) {
            throw new PfErro('PF-TRO-003', [], null, 409);
        }
        if ($dispensar && mb_strlen($motivo) < 5) {
            throw new PfErro('PF-TRO-004');
        }
        $lin = $dispensar ? [] : [['id' => $f['alvo']['id'], 'era' => $f['alvo']['venc'], 'vai' => $f['alvo']['venc'], 'valor' => $f['alvo']['valor'], 'certo' => $f['alvo']['certo'], 'ajuste' => true]];
        return self::gravar($dispensar ? 'dispensa' : 'diferenca', ['cliente' => self::ficha($cli), 'hoje' => Calendario::hoje(), 'divisor' => Acerto::DIVISOR, 'feita' => $f, 'registro' => null], [
            'de' => $f['de'], 'para' => $f['para'], 'ini' => $f['a'], 'fim' => $f['b'], 'ref' => $f['titulo'],
            'certo' => $dispensar ? 0.0 : $f['alvo']['certo'], 'dif' => $f['dif'], 'motivo' => $motivo], $lin, $usuario);
    }

    private static function gravar(string $tipo, array $c, array $d, array $linhas, string $usuario): array
    {
        $login = $c['cliente']['login'];
        $velhas = array_keys(array_filter(self::situacoes(Db::todos('SELECT * FROM tab_pfin_troca WHERE substituido_por IS NULL AND login = ? AND tipo = ?', [$login, $tipo])),
            fn($s) => in_array($s['status'], ['pendente', 'aguardando'], true)));
        $id = Db::transacao(function () use ($tipo, $c, $d, $linhas, $usuario, $login, $velhas) {
            Db::exec('INSERT INTO tab_pfin_troca (login, nome, tipo, de, para, ini, fim, ref_titulo, certo, diferenca, motivo, detalhe, usuario, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())',
                [$login, $c['cliente']['nome'], $tipo, $d['de'], $d['para'], $d['ini'], $d['fim'], $d['ref'], $d['certo'], $d['dif'], $d['motivo'],
                 json_encode($c, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), substr($usuario, 0, 60)]);
            $id = (int) Db::ultimoId();
            if ($velhas) { // refeita antes de terminar: vale a ultima
                Db::exec('UPDATE tab_pfin_troca SET substituido_por = ? WHERE id IN (' . implode(',', array_map('intval', $velhas)) . ')', [$id]);
            }
            foreach ($linhas as $k => $l) {
                Db::exec('INSERT INTO tab_pfin_troca_titulo (troca_id, ordem, titulo, era, vencimento, valor, certo, ajuste) VALUES (?,?,?,?,?,?,?,?)',
                    [$id, $k + 1, $l['id'], $l['era'], $l['vai'], $l['valor'], $l['certo'], $l['ajuste'] ? 1 : 0]);
            }
            return $id;
        });
        Auditoria::registrar('troca_' . $tipo, 'troca', $id, null, ['cliente' => $login] + $d);
        return self::ver($id);
    }

    public static function ver(int $id): array
    {
        $r = Db::um('SELECT * FROM tab_pfin_troca WHERE id = ?', [$id]);
        if ($r === null) {
            throw new PfErro('PF-TRO-005', [], null, 404);
        }
        $c = json_decode((string) $r['detalhe'], true);
        $c['registro'] = ['id' => $id, 'tipo' => $r['tipo'], 'usuario' => $r['usuario'], 'criado_em' => $r['criado_em'], 'motivo' => $r['motivo'],
                          'substituido' => $r['substituido_por'] !== null] + self::situacoes([$r])[$id];
        return $c;
    }

    public static function registradas(int $limite = 30, ?string $login = null): array
    {
        $rs = Db::todos('SELECT * FROM tab_pfin_troca WHERE substituido_por IS NULL' . ($login !== null ? ' AND login = ?' : '') . ' ORDER BY id DESC LIMIT ' . $limite, $login !== null ? [$login] : []);
        $sit = self::situacoes($rs);
        return array_map(fn($r) => ['id' => (int) $r['id'], 'login' => $r['login'], 'nome' => $r['nome'], 'tipo' => $r['tipo'], 'de' => (int) $r['de'], 'para' => (int) $r['para'],
            'certo' => (float) $r['certo'], 'usuario' => $r['usuario'], 'criado_em' => $r['criado_em']] + $sit[(int) $r['id']], $rs);
    }

    /**
     * Compara com os titulos de hoje: pendente (falta mexer) | aguardando (certo, falta pagar) | ok | diferente.
     * @return array<int,array{status:string,motivos:string[]}>
     */
    private static function situacoes(array $trocas): array
    {
        $saida = [];
        if (!$trocas) {
            return $saida;
        }
        $por = [];
        foreach (Db::todos('SELECT * FROM tab_pfin_troca_titulo WHERE troca_id IN (' . implode(',', array_map(fn($t) => (int) $t['id'], $trocas)) . ') ORDER BY troca_id, ordem') as $t) {
            $por[(int) $t['troca_id']][] = $t;
        }
        $lanc = Acerto::lancamentos(array_values(array_unique(array_column($trocas, 'login'))));
        $brl = fn($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
        $br = fn($d) => date('d/m/Y', strtotime((string) $d));
        foreach ($trocas as $tr) {
            $id = (int) $tr['id'];
            if ($tr['tipo'] === 'dispensa') {
                $saida[$id] = ['status' => 'ok', 'motivos' => []];
                continue;
            }
            $dele = $lanc[strtolower((string) $tr['login'])] ?? [];
            $usados = array_fill_keys(array_map(fn($t) => (int) $t['titulo'], $por[$id] ?? []), true);
            $dif = $mexer = [];
            $espera = false;
            $datas = 0;
            foreach ($por[$id] ?? [] as $t) {
                $x = $dele[(int) $t['titulo']] ?? null;
                if ($x !== null && (int) $x['deltitulo'] === 1) {
                    $x = null; // os titulos podem ser excluidos e gerados de novo com o dia novo
                }
                if ((int) $t['ajuste'] === 0) {
                    $datas += $x !== null && $x['status'] !== 'pago' && $x['venc'] !== $t['vencimento'] && $x['venc'] === $t['era'] ? 1 : 0;
                    continue;
                }
                $x = $x ?? Acerto::substituto((string) $t['vencimento'], $dele, $usados);
                if ($x === null) {
                    $mexer[] = 'Falta o título de ' . $br($t['vencimento']) . ', no valor de ' . $brl($t['certo']) . '.';
                } elseif ($x['status'] === 'pago') {
                    [$s, $m] = Acerto::conferir(['titulo' => $x['id'], 'acao' => 'mudar'] + $t, $dele, $usados);
                    if ($s === 'diferente') {
                        $dif[] = $m;
                    }
                } elseif (abs((float) $x['valor'] - (float) $t['certo']) >= 0.01) {
                    $mexer[] = 'O título ' . $x['id'] . ' ainda está com ' . $brl($x['valor']) . '; o certo é ' . $brl($t['certo']) . '.';
                } elseif ($x['venc'] === $t['era'] && $t['era'] !== $t['vencimento']) {
                    $mexer[] = 'O título ' . $x['id'] . ' ainda vence em ' . $br($x['venc']) . '; o certo é ' . $br($t['vencimento']) . '.';
                } else {
                    $espera = true;
                }
            }
            if ($datas) {
                $mexer[] = $datas === 1 ? 'Falta mudar o vencimento de 1 título.' : "Falta mudar o vencimento de $datas títulos.";
            }
            $saida[$id] = $dif ? ['status' => 'diferente', 'motivos' => $dif]
                : ($mexer ? ['status' => 'pendente', 'motivos' => $mexer] : ['status' => $espera ? 'aguardando' : 'ok', 'motivos' => []]);
        }
        return $saida;
    }

    public static function alerta(): ?array
    {
        if (!self::disponivel()) {
            return null;
        }
        $n = count(array_filter(self::registradas(200), fn($t) => $t['status'] === 'diferente' && $t['criado_em'] >= Acerto::mais(Calendario::hoje(), -90)));
        return !$n ? null : ['id' => 'troca', 'nivel' => 'aviso', 'titulo' => 'Troca de vencimento com valor diferente',
            'texto' => 'O atendente registrou um valor para a troca, e o cliente pagou outro.', 'qtd' => $n];
    }

    // ------------------------------------------------------------------ apoio

    private static function cliente(string $login): array
    {
        $c = Db::um('SELECT login, nome, uuid_cliente, plano, venc, mesref, cli_ativado, bloqueado, data_bloq, data_desativacao,
                            IFNULL(desconto, 0) AS desconto, IFNULL(acrescimo, 0) AS acrescimo FROM sis_cliente WHERE login = ?', [$login]);
        if ($c === null) {
            throw new PfErro('PF-ACE-001', [], null, 404);
        }
        return $c;
    }

    private static function ficha(array $c): array
    {
        $v = (float) str_replace(',', '.', (string) Db::valor('SELECT valor FROM sis_plano WHERE nome = ? LIMIT 1', [$c['plano']]));
        return ['login' => $c['login'], 'nome' => (string) $c['nome'], 'uuid' => $c['uuid_cliente'], 'plano' => (string) $c['plano'], 'dia' => (int) $c['venc'],
                'plano_valor' => $v > 0 ? round($v - (float) $c['desconto'] + (float) $c['acrescimo'], 2) : null];
    }

    private static function titulos(string $login, string $desde): array
    {
        return array_map(fn($t) => ['id' => (int) $t['id'], 'venc' => $t['venc'], 'status' => $t['status'], 'valor' => (float) $t['valor'], 'obs' => (string) $t['obs']],
            Db::todos("SELECT id, DATE(datavenc) AS venc, status, LEFT(obs, 255) AS obs, CAST(REPLACE(valor, ',', '.') AS DECIMAL(12,2)) AS valor FROM sis_lanc
                        WHERE login = ? AND deltitulo = 0 AND tipo = 'mensalidade' AND datavenc >= ? ORDER BY datavenc, id", [$login, $desde]));
    }

    /** O dia de vencimento por tras da data gravada, ou null se nao for de nenhum dos dias. */
    private static function nominal(string $venc, array $dias): ?string
    {
        $m = null;
        foreach ($dias as $d) {
            foreach ([0, -1] as $k) {
                $c = Acerto::noMes(substr($venc, 0, 7), $k, $d);
                $x = Acerto::dias($c, $venc);
                if ($x >= 0 && $x <= self::FOLGA && ($x <= 2 || (int) date('N', strtotime($venc)) === 1) && ($m === null || $c > $m)) {
                    $m = $c;
                }
            }
        }
        return $m;
    }

    /** Vencimentos ja gravados pelo MK-AUTH: mostram como ele pulou cada fim de semana e feriado. */
    private static function gravados(string $de, string $ate): array
    {
        $s = [];
        foreach (Db::todos("SELECT DATE(datavenc) AS d, COUNT(*) AS n FROM sis_lanc WHERE deltitulo = 0 AND tipo = 'mensalidade' AND datavenc >= ? AND datavenc < ? + INTERVAL 6 DAY GROUP BY 1", [$de, $ate]) as $r) {
            $s[$r['d']] = (int) $r['n'];
        }
        return $s;
    }

    /** Data em que o titulo do dia $d sai: a que os outros clientes ja tem; sem isso, pula o fim de semana. */
    private static function gravado(string $d, array $grav): string
    {
        $m = $d;
        for ($i = 0, $n = 4; $i <= self::FOLGA; $i++) {
            $x = Acerto::mais($d, $i);
            if (($grav[$x] ?? 0) > $n) {
                [$m, $n] = [$x, $grav[$x]];
            }
        }
        while ($n === 4 && (int) date('N', strtotime($m)) > 5) {
            $m = Acerto::mais($m, 1);
        }
        return $m;
    }
}
