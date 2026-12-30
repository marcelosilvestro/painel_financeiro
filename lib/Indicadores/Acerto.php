<?php
/**
 * painel_financeiro :: acerto de bloqueio — quanto cobrar de quem ficou sem acesso e volta.
 *
 * A conta e a do proprio MK-AUTH para "dias de uso": mensalidade / 30 x dias. O periodo de cada
 * titulo vai do dia de vencimento do cliente num mes ao mesmo dia do mes seguinte (o vencimento
 * gravado pula fim de semana e feriado; o periodo nao). Dias bloqueado ou desativado saem da conta
 * quando o bloqueio durou o minimo configurado.
 *
 * SOMENTE LEITURA em sis_lanc: a tela diz o que fazer, e o atendente faz no MK-AUTH. O acerto
 * registrado guarda o valor certo de cada titulo, sempre recalculado aqui, nunca o que a tela mandou.
 */
final class Acerto
{
    public const DIVISOR = 30;
    /** A volta pode ser marcada para no maximo tantos dias a frente. */
    private const MAX_FUTURO = 7;
    /** Vencimento mais longe que isso do dia do cliente foi remarcado a mao. */
    private const FOLGA_DIA = 5;
    private const LIMITE_FILA = 300;

    public static function disponivel(): bool
    {
        return Db::tabelaExiste('tab_pfin_acerto') && Db::tabelaExiste('tab_pfin_aud_evento');
    }

    // ------------------------------------------------------------------ consultas da tela

    public static function buscar(string $q): array
    {
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $w = 'nome LIKE ? OR login LIKE ?';
        $p = [$like, $like];
        $num = preg_replace('/\D/', '', $q);
        if (strlen($num) >= 3 && preg_match('/^[\d.\/\- ]+$/', $q)) {
            $w .= " OR REPLACE(REPLACE(REPLACE(cpf_cnpj, '.', ''), '-', ''), '/', '') LIKE ?";
            $p[] = $num . '%';
        }
        return array_map(fn($r) => ['login' => $r['login'], 'nome' => $r['nome'], 'plano' => $r['plano'],
                                    'ativo' => $r['cli_ativado'] === 's', 'bloqueado' => $r['bloqueado'] === 'sim'],
            Db::todos("SELECT login, nome, plano, cli_ativado, bloqueado FROM sis_cliente WHERE $w ORDER BY cli_ativado, nome LIMIT 12", $p));
    }

    /** Ativos sem acesso ha mais tempo que o minimo, com o acerto se voltassem hoje. */
    public static function fila(): array
    {
        $min = Config::int('acerto_dias_min');
        $saida = [];
        foreach (Db::todos("SELECT login FROM sis_cliente WHERE bloqueado = 'sim' AND cli_ativado = 's' ORDER BY data_bloq LIMIT " . self::LIMITE_FILA) as $r) {
            $c = self::calcular($r['login'], null, false);
            if ($c['situacao']['dias'] >= $min) {
                $saida[] = ['login' => $r['login'], 'nome' => $c['cliente']['nome'], 'desde' => $c['situacao']['desde'],
                            'dias' => $c['situacao']['dias'], 'sistema' => $c['sistema'], 'agora' => $c['agora']];
            }
        }
        usort($saida, fn($a, $b) => $b['dias'] <=> $a['dias']);
        return $saida;
    }

    // ------------------------------------------------------------------ a conta

    /** @param int[] $fora titulos que o atendente tirou da conta */
    public static function calcular(string $login, ?string $volta, bool $juros, array $fora = []): array
    {
        $cli = Db::um('SELECT login, nome, uuid_cliente, plano, venc, mesref, cli_ativado, bloqueado,
                              IFNULL(desconto, 0) AS desconto, IFNULL(acrescimo, 0) AS acrescimo FROM sis_cliente WHERE login = ?', [$login]);
        if ($cli === null) {
            throw new PfErro('PF-ACE-001', [], null, 404);
        }
        $hoje = Calendario::hoje();
        $volta = $volta ?? $hoje;
        if ($volta > self::mais($hoje, self::MAX_FUTURO)) {
            throw new PfErro('PF-ACE-003', ['dias' => self::MAX_FUTURO]);
        }
        $min = Config::int('acerto_dias_min');
        $blocos = self::blocos(AudProcessa::semAcesso($login), $volta, $min);
        $ult = $blocos ? $blocos[count($blocos) - 1] : null;
        if ($ult !== null && $ult['aberto'] && $volta < $ult['de']) {
            throw new PfErro('PF-ACE-004', ['desde' => $ult['de']]);
        }
        $aberto = $ult !== null && $ult['aberto'];
        $ref = $aberto ? max($volta, $hoje) : $hoje;

        $plano = (float) str_replace(',', '.', (string) Db::valor('SELECT valor FROM sis_plano WHERE nome = ? LIMIT 1', [$cli['plano']]));
        $liquido = $plano > 0 ? $plano - (float) $cli['desconto'] + (float) $cli['acrescimo'] : 0.0;
        $dia = (int) $cli['venc'];

        $linhas = [];
        $vistos = [];
        $temFuturo = false;
        foreach (Db::todos("SELECT id, DATE(datavenc) AS venc, CAST(REPLACE(valor, ',', '.') AS DECIMAL(12,2)) AS valor, LEFT(obs, 255) AS obs,
                                   IFNULL(percmulta, 0) AS percmulta, IFNULL(percmora, 0) AS percmora
                              FROM sis_lanc WHERE login = ? AND deltitulo = 0 AND status <> 'pago' AND tipo = 'mensalidade'
                               AND datavenc IS NOT NULL AND datavenc < ? + INTERVAL 65 DAY ORDER BY datavenc, id", [$login, $ref]) as $t) {
            $l = self::linha($t, $dia, strtolower((string) $cli['mesref']), $liquido, $blocos, $ref, $juros);
            // do futuro so interessa a proxima fatura e a que ainda pega um pedaco do bloqueio
            if ($l['fut'] && $temFuturo && $l['blo'] === 0) {
                continue;
            }
            $temFuturo = $temFuturo || $l['fut'];
            $l['repetido'] = isset($vistos[$l['fim']]);
            $vistos[$l['fim']] = true;
            $l['incl'] = !in_array($l['id'], $fora, true);
            $linhas[] = $l;
        }
        $soma = fn(callable $f) => round(array_sum(array_map(fn($l) => $l['incl'] ? $f($l) : 0.0, $linhas)), 2);
        $prox = array_values(array_filter($linhas, fn($l) => $l['fut'] && $l['incl']))[0] ?? null;

        return [
            'cliente'  => ['login' => $cli['login'], 'nome' => (string) $cli['nome'], 'uuid' => $cli['uuid_cliente'], 'plano' => (string) $cli['plano'],
                           'mensal' => $liquido > 0 ? round($liquido, 2) : null, 'dia' => $dia ?: null, 'ativo' => $cli['cli_ativado'] === 's'],
            'situacao' => ['tipo' => $aberto ? ($cli['cli_ativado'] === 's' ? 'bloqueado' : 'desativado') : 'liberado',
                           'desde' => $aberto ? $ult['de'] : null, 'dias' => $aberto ? $ult['dias'] : 0],
            'hoje' => $hoje, 'volta' => $volta, 'juros' => $juros, 'minimo' => $min, 'divisor' => self::DIVISOR,
            'blocos' => $blocos, 'linhas' => $linhas,
            'agora'    => $soma(fn($l) => $l['fut'] ? 0.0 : $l['certo'] + $l['juros']),
            'multa'    => $soma(fn($l) => $l['juros']),
            'sistema'  => $soma(fn($l) => $l['fut'] ? 0.0 : $l['valor']),
            'desconto' => $soma(fn($l) => $l['valor'] - $l['certo']),
            'proxima'  => $prox === null ? null : ['venc' => $prox['venc'], 'certo' => $prox['certo'], 'uso' => $prox['uso'], 'cheio' => $prox['cheio']],
            'outros'   => (float) Db::valor("SELECT IFNULL(SUM(CAST(REPLACE(valor, ',', '.') AS DECIMAL(12,2))), 0) FROM sis_lanc
                                              WHERE login = ? AND deltitulo = 0 AND status <> 'pago' AND tipo <> 'mensalidade' AND datavenc < ? + INTERVAL 1 DAY", [$login, $ref]),
            'log_desde' => AudProcessa::desde(),
            'registro' => null,
        ];
    }

    private static function linha(array $t, int $dia, string $mesref, float $liquido, array $blocos, string $ref, bool $juros): array
    {
        [$ini, $fim, $remarcado] = self::periodo($t['venc'], $dia, $mesref);
        $tot = self::dias($ini, $fim);
        $blo = 0;
        foreach ($blocos as $b) {
            if ($b['vale']) {
                $blo += max(0, self::dias(max($b['de'], $ini), min($b['ate'], $fim)));
            }
        }
        $uso = $tot - $blo;
        $valor = (float) $t['valor'];
        // titulo que ja nasceu proporcional: a base e a mensalidade, e o resultado nunca passa do titulo
        $parcial = $liquido > 0 && $valor < 0.95 * $liquido && preg_match('/\bdias?\b/iu', (string) $t['obs']) === 1;
        $mensal = $parcial ? $liquido : $valor;
        $cheio = $blo === 0 || $uso >= self::DIVISOR;
        $certo = $cheio ? $valor : min($valor, round($mensal / self::DIVISOR * $uso, 2));
        $fut = $t['venc'] > $ref;
        $j = $juros && !$fut && $certo > 0
            ? round($certo * ((float) $t['percmulta'] + (float) $t['percmora'] * self::dias($t['venc'], $ref)) / 100, 2) : 0.0;
        if ($t['venc'] === $ref) {
            $j = 0.0;
        }
        return ['id' => (int) $t['id'], 'venc' => $t['venc'], 'ini' => $ini, 'fim' => $fim, 'tot' => $tot, 'uso' => $uso, 'blo' => $blo,
                'valor' => $valor, 'mensal' => round($mensal, 2), 'certo' => $certo, 'juros' => $j, 'fut' => $fut, 'cheio' => $cheio,
                'parcial' => $parcial, 'remarcado' => $remarcado,
                'acao' => $certo < 0.01 ? 'excluir' : (abs($certo - $valor) < 0.01 ? 'receber' : 'mudar')];
    }

    /** @return array{0:string,1:string,2:bool} inicio, fim, vencimento fora do dia do cliente */
    private static function periodo(string $venc, int $dia, string $mesref): array
    {
        $nominal = $venc;
        $remarcado = false;
        if ($dia >= 1 && $dia <= 31) {
            $melhor = null;
            foreach ([-1, 0, 1] as $m) {
                $c = self::noMes(substr($venc, 0, 7), $m, $dia);
                if ($melhor === null || abs(self::dias($c, $venc)) < abs(self::dias($melhor, $venc))) {
                    $melhor = $c;
                }
            }
            $remarcado = abs(self::dias($melhor, $venc)) > self::FOLGA_DIA;
            $nominal = $remarcado ? $venc : $melhor;
        }
        $d = $remarcado || $dia < 1 ? (int) substr($venc, 8, 2) : $dia;
        $mes = substr($nominal, 0, 7);
        return $mesref === 'ant' || $mesref === '' ? [self::noMes($mes, -1, $d), $nominal, $remarcado] : [$nominal, self::noMes($mes, 1, $d), $remarcado];
    }

    /**
     * Intervalos sem acesso em dias. Duas interrupcoes separadas por ate 1 dia sao uma so: o cliente
     * liberado as 8:42 e bloqueado de novo as 9:00 nao voltou.
     */
    private static function blocos(array $ints, string $volta, int $min): array
    {
        usort($ints, fn($a, $b) => $a[0] <=> $b[0]);
        $s = [];
        foreach ($ints as [$a, $b, $tipo]) {
            $de = date('Y-m-d', $a);
            $aberto = $b === PHP_INT_MAX;
            $ate = $aberto ? '9999-12-31' : date('Y-m-d', $b);
            $n = count($s) - 1;
            if ($n >= 0 && ($s[$n]['aberto'] || self::dias($s[$n]['ate'], $de) <= 1)) {
                $s[$n]['ate'] = max($s[$n]['ate'], $ate);
                $s[$n]['aberto'] = $s[$n]['aberto'] || $aberto;
                if ($s[$n]['tipo'] !== $tipo) {
                    $s[$n]['tipo'] = 'desativado';
                }
            } else {
                $s[] = ['de' => $de, 'ate' => $ate, 'aberto' => $aberto, 'tipo' => $tipo];
            }
        }
        $saida = [];
        foreach ($s as $b) {
            if ($b['aberto']) {
                $b['ate'] = max($volta, $b['de']);
            }
            $b['dias'] = self::dias($b['de'], $b['ate']);
            if ($b['dias'] > 0 || $b['aberto']) {
                $b['vale'] = $b['dias'] >= $min;
                $saida[] = $b;
            }
        }
        return $saida;
    }

    // ------------------------------------------------------------------ registro

    /** Guarda o acerto. Tudo e recalculado aqui. */
    public static function registrar(string $login, ?string $volta, bool $juros, array $fora, string $usuario): array
    {
        $c = self::calcular($login, $volta, $juros, $fora);
        $lin = array_values(array_filter($c['linhas'], fn($l) => $l['incl']));
        if (!array_filter($lin, fn($l) => $l['acao'] !== 'receber')) {
            throw new PfErro('PF-ACE-002', ['minimo' => $c['minimo']], null, 409);
        }
        $id = Db::transacao(function () use ($c, $lin, $usuario) {
            $marc = implode(',', array_fill(0, count($lin), '?'));
            Db::exec("INSERT INTO tab_pfin_acerto (login, nome, volta, agora, desconto, multa, detalhe, usuario, criado_em) VALUES (?,?,?,?,?,?,?,?,NOW())",
                [$c['cliente']['login'], $c['cliente']['nome'], $c['volta'], $c['agora'], $c['desconto'], $c['multa'],
                 json_encode($c, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), substr($usuario, 0, 60)]);
            $id = Db::ultimoId();
            // refazer o acerto dos mesmos titulos: vale o ultimo
            $velhos = array_map('intval', array_column(Db::todos("SELECT DISTINCT acerto_id FROM tab_pfin_acerto_titulo WHERE titulo IN ($marc)",
                array_column($lin, 'id')), 'acerto_id'));
            if ($velhos) {
                Db::exec('UPDATE tab_pfin_acerto SET substituido_por = ? WHERE substituido_por IS NULL AND id IN (' . implode(',', $velhos) . ')', [$id]);
            }
            foreach ($lin as $l) {
                Db::exec('INSERT INTO tab_pfin_acerto_titulo (acerto_id, titulo, login, vencimento, valor, certo, acao) VALUES (?,?,?,?,?,?,?)',
                    [$id, $l['id'], $c['cliente']['login'], $l['venc'], $l['valor'], $l['certo'], $l['acao']]);
            }
            return (int) $id;
        });
        Auditoria::registrar('acerto_registrado', 'acerto', $id, null, ['cliente' => $c['cliente']['login'], 'volta' => $c['volta'],
            'agora' => $c['agora'], 'desconto' => $c['desconto'], 'titulos' => array_column($lin, 'certo', 'id'), 'fora' => $fora]);
        return self::ver($id);
    }

    /** O acerto como foi registrado, com a situacao de hoje. */
    public static function ver(int $id): array
    {
        $r = Db::um('SELECT * FROM tab_pfin_acerto WHERE id = ?', [$id]);
        if ($r === null) {
            throw new PfErro('PF-ACE-005', [], null, 404);
        }
        $c = json_decode((string) $r['detalhe'], true);
        $sit = self::situacoes([$r])[$id];
        $c['registro'] = ['id' => $id, 'usuario' => $r['usuario'], 'criado_em' => $r['criado_em'],
                          'substituido' => $r['substituido_por'] !== null, 'status' => $sit['status'], 'motivos' => $sit['motivos']];
        return $c;
    }

    /** Ultimos acertos que valem. */
    public static function registrados(int $limite = 30, ?string $login = null): array
    {
        $rs = Db::todos('SELECT id, login, nome, volta, agora, desconto, multa, usuario, criado_em, substituido_por FROM tab_pfin_acerto
                          WHERE substituido_por IS NULL' . ($login !== null ? ' AND login = ?' : '') . ' ORDER BY id DESC LIMIT ' . $limite, $login !== null ? [$login] : []);
        $sit = self::situacoes($rs);
        return array_map(fn($r) => ['id' => (int) $r['id'], 'login' => $r['login'], 'nome' => $r['nome'], 'agora' => (float) $r['agora'],
            'desconto' => (float) $r['desconto'], 'usuario' => $r['usuario'], 'criado_em' => $r['criado_em']] + $sit[(int) $r['id']], $rs);
    }

    /**
     * Compara cada acerto com os titulos de hoje: ok | pendente (falta mexer ou receber) | diferente.
     * @return array<int,array{status:string,motivos:string[]}>
     */
    private static function situacoes(array $acertos): array
    {
        if (!$acertos) {
            return [];
        }
        $ids = array_map(fn($a) => (int) $a['id'], $acertos);
        $por = [];
        foreach (Db::todos('SELECT * FROM tab_pfin_acerto_titulo WHERE acerto_id IN (' . implode(',', $ids) . ') ORDER BY vencimento, titulo') as $t) {
            $por[(int) $t['acerto_id']][] = $t;
        }
        $lanc = self::lancamentos(array_values(array_unique(array_column($acertos, 'login'))));
        $saida = [];
        foreach ($ids as $k => $id) {
            $dele = $lanc[strtolower((string) $acertos[$k]['login'])] ?? [];
            $usados = array_fill_keys(array_map(fn($t) => (int) $t['titulo'], $por[$id] ?? []), true);
            $mot = [];
            $pend = false;
            foreach ($por[$id] ?? [] as $t) {
                [$s, $m] = self::conferir($t, $dele, $usados);
                $pend = $pend || $s === 'pendente';
                if ($s === 'diferente') {
                    $mot[] = $m;
                }
            }
            $saida[$id] = ['status' => $mot ? 'diferente' : ($pend ? 'pendente' : 'ok'), 'motivos' => $mot];
        }
        return $saida;
    }

    /** Mensalidades de cada cliente, por login em minusculas e id. */
    public static function lancamentos(array $logins): array
    {
        $lanc = [];
        foreach (Db::todos("SELECT id, login, DATE(datavenc) AS venc, DATE(datapag) AS pag, status, deltitulo, IFNULL(percmulta, 0) AS percmulta, IFNULL(percmora, 0) AS percmora,
                                   CAST(REPLACE(valor, ',', '.') AS DECIMAL(12,2)) AS valor, CAST(REPLACE(IFNULL(valorpag, '0'), ',', '.') AS DECIMAL(12,2)) AS pago
                              FROM sis_lanc WHERE tipo = 'mensalidade' AND login IN (" . implode(',', array_fill(0, count($logins), '?')) . ')', $logins) as $r) {
            $lanc[strtolower((string) $r['login'])][(int) $r['id']] = $r;
        }
        return $lanc;
    }

    /** Titulo vivo mais perto do vencimento (ate 20 dias) que ainda nao responde por outro. */
    public static function substituto(string $venc, array $dele, array &$usados): ?array
    {
        $x = null;
        foreach ($dele as $id => $r) {
            $d = abs(self::dias($venc, (string) $r['venc']));
            if ((int) $r['deltitulo'] === 0 && !isset($usados[$id]) && $d <= 20 && ($x === null || $d < abs(self::dias($venc, (string) $x['venc'])))) {
                $x = $r;
            }
        }
        if ($x !== null) {
            $usados[(int) $x['id']] = true;
        }
        return $x;
    }

    /** @return array{0:string,1:string} */
    public static function conferir(array $t, array $dele, array &$usados): array
    {
        $certo = (float) $t['certo'];
        $brl = fn($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
        $quem = 'Vencimento ' . date('d/m/Y', strtotime((string) $t['vencimento'])) . ': ';
        $x = $dele[(int) $t['titulo']] ?? null;
        $vivo = $x !== null && (int) $x['deltitulo'] === 0;
        if ($t['acao'] === 'excluir') {
            if (!$vivo) {
                return ['ok', ''];
            }
            return $x['status'] === 'pago' ? ['diferente', $quem . 'não era para cobrar, e foram pagos ' . $brl($x['pago']) . '.'] : ['pendente', ''];
        }
        if (!$vivo) {
            // excluido e gerado de novo com o valor certo: procura o substituto mais perto do vencimento
            $x = self::substituto((string) $t['vencimento'], $dele, $usados);
            if ($x === null) {
                return ['diferente', $quem . 'era para cobrar ' . $brl($certo) . ', e o título foi excluído.'];
            }
        }
        if ($x['status'] !== 'pago') {
            return ['pendente', ''];
        }
        $pago = (float) $x['pago'];
        $teto = $certo * (1 + ((float) $x['percmulta'] + (float) $x['percmora'] * max(0, self::dias((string) $x['venc'], (string) $x['pag']))) / 100) + 1;
        if ($pago < $certo - 1 || $pago > $teto) {
            return ['diferente', $quem . 'o certo era ' . $brl($certo) . ', e foram pagos ' . $brl($pago) . '.'];
        }
        return ['ok', ''];
    }

    /** Alerta da Visao Geral, para quem audita. */
    public static function alerta(): ?array
    {
        if (!self::disponivel()) {
            return null;
        }
        $dif = array_filter(self::registrados(200), fn($a) => $a['status'] === 'diferente'
            && $a['criado_em'] >= self::mais(Calendario::hoje(), -60));
        return !$dif ? null : ['id' => 'acerto', 'nivel' => 'aviso', 'titulo' => 'Acerto de bloqueio com valor diferente',
            'texto' => 'O atendente registrou um valor, e o cliente pagou outro ou o título foi excluído.', 'qtd' => count($dif)];
    }

    /** Nome, CNPJ e telefone do provedor para o demonstrativo. */
    public static function provedor(): array
    {
        $r = Db::tabelaExiste('sis_provedor') ? Db::um('SELECT nome, cnpj, fone FROM sis_provedor LIMIT 1') : null;
        return ['nome' => trim((string) ($r['nome'] ?? '')), 'cnpj' => trim((string) ($r['cnpj'] ?? '')), 'fone' => trim((string) ($r['fone'] ?? ''))];
    }

    // ------------------------------------------------------------------ datas

    public static function dias(string $a, string $b): int
    {
        return (int) round((strtotime($b . ' 12:00:00') - strtotime($a . ' 12:00:00')) / 86400);
    }

    public static function mais(string $d, int $n): string
    {
        return (new DateTimeImmutable($d))->modify(($n >= 0 ? '+' : '') . "$n day")->format('Y-m-d');
    }

    /** O dia $dia do mes "AAAA-MM" deslocado de $n meses, limitado ao ultimo dia. */
    public static function noMes(string $mes, int $n, int $dia): string
    {
        $m = (new DateTimeImmutable("$mes-01"))->modify(($n >= 0 ? '+' : '') . "$n month");
        return $m->format('Y-m-') . sprintf('%02d', min($dia, (int) $m->format('t')));
    }
}
