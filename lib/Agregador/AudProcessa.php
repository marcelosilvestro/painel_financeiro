<?php
/**
 * painel_financeiro :: motor da auditoria de boletos.
 *
 * Pergunta que ele responde: alguma exclusao de titulo deixou um cliente que USOU a internet sem
 * cobranca no mes? A unidade e o par cliente + mes de vencimento, nunca o titulo isolado: excluir e
 * gerar de novo e rotina, ficar sem nenhum titulo e que importa.
 *
 * Fontes, todas somente leitura: sis_ativ (quem excluiu/estornou), sis_lanc (o que sobrou no mes),
 * sis_cliente e sis_plano (cadastro), radacct (se o cliente se conectou). Grava so em tab_pfin_aud_*.
 *
 * Conectado nao e usando: com bloqueio por pool o cliente cortado continua com sessao no RADIUS.
 * Por isso as horas de uso descontam os periodos de bloqueio registrados no log.
 *
 * Suspeita NAO e prova: o motor ordena o que uma pessoa precisa olhar, e o parecer e dela.
 */
final class AudProcessa
{
    /** Muda quando a REGRA muda: a proxima execucao reclassifica a historia inteira. */
    public const VERSAO = '2';

    /** codigo => [nivel, descricao]. "sem_cobranca" sobe para "alta" conforme os pontos. */
    public const TIPOS = [
        'substituido'  => ['ok',  'Substituído por outro título'],
        'plano'        => ['ok',  'Troca de plano ou desconto'],
        'dias_uso'     => ['ok',  'Cobrança proporcional (dias de uso)'],
        'cancelado'    => ['ok',  'Cliente cancelado'],
        'isento'       => ['ok',  'Cliente isento'],
        'somado'       => ['ok',  'Somado na fatura seguinte'],
        'pacote'       => ['ok',  'Pacote de meses já cobrado'],
        'acerto'       => ['ok',  'Acerto de bloqueio registrado'],
        'troca'        => ['ok',  'Troca de vencimento registrada'],
        'retroativo'   => ['ok',  'Mês antigo gerado por engano'],
        'bloqueado'    => ['ok',  'Cliente bloqueado no período'],
        'sem_uso'      => ['ok',  'Sem uso no período'],
        'restaurado'   => ['ok',  'Título restaurado'],
        'menor'        => ['rev', 'Trocado por valor menor'],
        'cancel_div'   => ['rev', 'Dívida apagada no cancelamento'],
        'perdao'       => ['rev', 'Dívida perdoada após bloqueio'],
        'reativado'    => ['rev', 'Dívida apagada na reativação'],
        'futuro'       => ['rev', 'Mês futuro sem cobrança'],
        'cli_apagado'  => ['rev', 'Cadastro do cliente apagado'],
        'nao_gerado'   => ['rev', 'Nenhum título gerado no mês'],
        'sem_cobranca' => ['rev', 'Mês sem cobrança'],
    ];

    /** Pontos de "sem_cobranca". A tela mostra a mesma conta. */
    public const PONTOS = ['base' => 40, 'uso' => 25, 'apos' => 15, 'estorno' => 10, 'motivo' => 10, 'vizinho' => 5];
    public const PONTOS_ALTA = 75;

    /** Dias entre a exclusao e a desativacao em que as duas coisas ainda sao o mesmo assunto. */
    private const DIAS_CANCELAMENTO = 30;

    /** Dias desativado a partir dos quais a volta do cliente explica a divida apagada. */
    private const DIAS_INATIVO = 30;

    /** Intervalo minimo entre leituras incrementais (sis_ativ nao tem indice por data). */
    private const MINUTOS_INCREMENTAL = 55;

    private static ?array $faixaRad = null;

    public static function disponivel(): bool
    {
        return Db::tabelaExiste('tab_pfin_aud_caso') && Db::tabelaExiste('sis_ativ');
    }

    // ------------------------------------------------------------------ execucao

    /** Noturno: le o log novo e reclassifica a janela recente (ou tudo). */
    public static function executar(bool $completo = false): array
    {
        if (!self::disponivel()) {
            return ['eventos' => 0, 'casos' => 0, 'disponivel' => false];
        }
        self::$faixaRad = null;
        $completo = $completo || Config::get('aud_versao') !== self::VERSAO;
        [$novos] = self::lerEventos();
        $desde = self::desde();
        $n = 0;
        if ($desde !== null) {
            $janela = $completo ? $desde : max($desde, (new DateTimeImmutable(Calendario::hoje()))
                ->modify('-' . Config::int('aud_meses') . ' month')->format('Y-m-d'));
            $idx = Db::dicaIndice('sis_lanc', 'deltitulo');
            $chaves = [];
            foreach (Db::todos("SELECT DISTINCT login, DATE_FORMAT(datavenc, '%Y-%m') AS mes FROM sis_lanc $idx
                                 WHERE deltitulo = 1 AND datadel >= ? AND datavenc IS NOT NULL AND (datadel >= ? OR datavenc >= ?)
                                   AND tipo IN " . Calendario::sqlTiposReceita(), [$desde, $janela, $janela]) as $r) {
                $chaves[self::k($r['login'])][$r['mes']] = true;
            }
            // casos ja gravados na mesma janela: um titulo restaurado precisa sair da lista
            foreach (Db::todos('SELECT login, mes FROM tab_pfin_aud_caso WHERE excluido_em >= ? OR vencimento >= ?', [$janela, $janela]) as $r) {
                $chaves[self::k($r['login'])][$r['mes']] = true;
            }
            foreach (self::semTitulo(substr($janela, 0, 7)) as $login => $meses) {
                $chaves[$login] = ($chaves[$login] ?? []) + $meses;
            }
            $n = self::processar($chaves, $desde);
        }
        self::aplicarPareceres();
        Config::set('aud_versao', self::VERSAO, 'cron', true);
        Config::set('aud_lido_em', (string) Db::valor('SELECT NOW()'), 'cron', true);
        return ['eventos' => $novos, 'casos' => $n, 'disponivel' => true];
    }

    /** De hora em hora: so os clientes com exclusao ou estorno novo no log. */
    public static function incremental(): array
    {
        $nada = ['eventos' => 0, 'casos' => 0];
        if (!self::disponivel() || Config::get('aud_versao') !== self::VERSAO) {
            return $nada; // a primeira passada e do noturno
        }
        $em = Config::get('aud_lido_em');
        if ($em !== '' && (int) Db::valor('SELECT TIMESTAMPDIFF(MINUTE, ?, NOW())', [$em]) < self::MINUTOS_INCREMENTAL) {
            return $nada;
        }
        self::$faixaRad = null;
        [$novos, $titulos] = self::lerEventos();
        $n = 0;
        $desde = self::desde();
        if ($titulos && $desde !== null) {
            $chaves = [];
            foreach (array_chunk($titulos, 500) as $lote) {
                foreach (Db::todos("SELECT login, DATE_FORMAT(datavenc, '%Y-%m') AS mes FROM sis_lanc
                                     WHERE deltitulo = 1 AND datavenc IS NOT NULL AND tipo IN " . Calendario::sqlTiposReceita() . '
                                       AND id IN (' . self::marcas($lote) . ')', $lote) as $r) {
                    $chaves[self::k($r['login'])][$r['mes']] = true;
                }
            }
            $n = self::processar($chaves, $desde);
            self::aplicarPareceres();
        }
        Config::set('aud_lido_em', (string) Db::valor('SELECT NOW()'), 'cron', true);
        return ['eventos' => $novos, 'casos' => $n];
    }

    /** Primeiro dia coberto pelo log: antes dele nao se sabe quem excluiu. */
    public static function desde(): ?string
    {
        $v = Db::valor("SELECT DATE(MIN(data)) FROM tab_pfin_aud_evento WHERE acao = 'exclusao'");
        return $v === null ? null : (string) $v;
    }

    // ------------------------------------------------------------------ log do MK-AUTH

    /**
     * Copia os registros novos de sis_ativ. O id nao e sequencial, entao a leitura e por data, com
     * um dia de sobreposicao; a chave primaria descarta o que ja foi copiado.
     *
     * @return array{0:int,1:int[]} linhas novas e titulos excluidos ou estornados nelas
     */
    private static function lerEventos(): array
    {
        // versao nova do motor pode ler tipos de registro que a anterior ignorava: rele tudo
        $ult = Config::get('aud_versao') !== self::VERSAO ? '1970-01-01'
            : (Db::valor('SELECT MAX(data) - INTERVAL 1 DAY FROM tab_pfin_aud_evento') ?? '1970-01-01');
        $rows = Db::todos(
            "SELECT id, data, login, ip, tipo, LEFT(registro, 400) AS registro FROM sis_ativ
              WHERE data >= ? AND ((tipo = 'admin' AND (registro LIKE 'deletou titulo %' OR registro LIKE 'estornou o titulo %'))
                                OR (tipo = 'central' AND (registro LIKE '%alterados:%plano%' OR registro LIKE 'bloqueado por %'
                                    OR registro LIKE 'desbloqueado %' OR registro LIKE '% bloqueou o acesso%' OR registro LIKE '% desbloqueou o acesso%'
                                    OR registro LIKE '%desativou %' OR registro LIKE 'usuario % ativou o cliente%')))", [$ult]);
        $ja = [];
        foreach (Db::todos('SELECT ativ_id FROM tab_pfin_aud_evento WHERE data >= ?', [$ult]) as $r) {
            $ja[$r['ativ_id']] = true;
        }
        $ev = [];
        $titulos = [];
        foreach ($rows as $r) {
            if (isset($ja[$r['id']])) {
                continue;
            }
            $x = ['ativ_id' => $r['id'], 'data' => $r['data'], 'acao' => '', 'titulo' => null, 'cliente' => null,
                  'usuario' => (string) $r['login'], 'ip' => $r['ip'], 'motivo' => null];
            $reg = (string) $r['registro'];
            if ($r['tipo'] === 'central') {
                $x['cliente'] = (string) $r['login'];
                if (preg_match('/^(\S+) alterou .*alterados:.*\bplano\b/su', $reg, $m)) {
                    $x['acao'] = 'plano';
                    $x['usuario'] = $m[1];
                } elseif (preg_match('/^bloqueado por atraso no titulo 0*(\d+)/', $reg, $m)) {
                    $x['acao'] = 'bloqueio';
                    $x['titulo'] = (int) $m[1];
                    $x['usuario'] = 'mk-bot';
                } elseif (preg_match('/^(\S+) (des)?bloqueou o acesso/', $reg, $m)) {
                    $x['acao'] = ($m[2] ?? '') === 'des' ? 'desbloq' : 'bloqueio';
                    $x['usuario'] = $m[1];
                } elseif (preg_match('/^(?:des)?bloqueado /', $reg, $m)) {
                    $x['acao'] = str_starts_with($reg, 'des') ? 'desbloq' : 'bloqueio';
                    $x['usuario'] = 'mk-bot';
                } elseif (preg_match('/^(\S+) desativou (?:o cliente|\S+ pelo motivo|pelo motivo)/', $reg, $m)) {
                    $x['acao'] = 'desativou';
                    $x['usuario'] = $m[1];
                } elseif (preg_match('/^usuario (\S+) ativou o cliente/', $reg, $m)) {
                    $x['acao'] = 'ativou';
                    $x['usuario'] = $m[1];
                } else {
                    continue;
                }
            } elseif (preg_match('/^deletou titulo 0*(\d+)(?: pelo motivo:\s*(.*))?$/su', $reg, $m)) {
                $x['acao'] = 'exclusao';
                $x['titulo'] = (int) $m[1];
                $x['motivo'] = mb_substr(trim($m[2] ?? ''), 0, 255);
            } elseif (preg_match('/^estornou o titulo de numero 0*(\d+)/', $reg, $m)) {
                $x['acao'] = 'estorno';
                $x['titulo'] = (int) $m[1];
            } else {
                continue;
            }
            $ev[] = $x;
            if ($x['acao'] === 'exclusao' || $x['acao'] === 'estorno') {
                $titulos[$x['titulo']] = true;
            }
        }
        $cols = ['ativ_id', 'data', 'acao', 'titulo', 'cliente', 'usuario', 'ip', 'motivo'];
        foreach (array_chunk($ev, 400) as $lote) {
            $p = [];
            foreach ($lote as $x) {
                foreach ($cols as $c) {
                    $p[] = $x[$c];
                }
            }
            Db::exec('INSERT IGNORE INTO tab_pfin_aud_evento (' . implode(',', $cols) . ') VALUES '
                . implode(',', array_fill(0, count($lote), '(?,?,?,?,?,?,?,?)')), $p);
        }
        return [count($ev), array_keys($titulos)];
    }

    // ------------------------------------------------------------------ classificacao

    /** @param array<string,array<string,true>> $chaves login => [mes => true] */
    private static function processar(array $chaves, string $desde): int
    {
        $total = 0;
        $operadores = [];
        foreach (Db::todos("SELECT DISTINCT usuario FROM tab_pfin_aud_evento WHERE acao = 'exclusao'") as $r) {
            $operadores[self::k($r['usuario'])] = true;
        }
        $planos = [];
        foreach (Db::todos('SELECT nome, valor FROM sis_plano') as $r) {
            $planos[self::k($r['nome'])] = (float) str_replace(',', '.', (string) $r['valor']);
        }
        $ctx = ['hoje' => Calendario::hoje(), 'desde' => $desde, 'operadores' => $operadores, 'planos' => $planos,
                'dif' => Config::int('aud_dif_menor'), 'horas' => Config::int('aud_horas_uso'),
                'dias_bloq' => Config::int('aud_dias_bloqueio')];

        foreach (array_chunk(array_map('strval', array_keys($chaves)), 200) as $logins) {
            $in = self::marcas($logins);
            $clientes = [];
            foreach (Db::todos("SELECT login, nome, uuid_cliente, plano, cli_ativado, data_desativacao, isento, mesref, bloqueado, data_desbloq,
                                       IFNULL(desconto, 0) AS desconto, IFNULL(acrescimo, 0) AS acrescimo
                                  FROM sis_cliente WHERE login IN ($in)", $logins) as $r) {
                $clientes[self::k($r['login'])] = $r;
            }
            $titulos = [];
            $ids = [];
            foreach (Db::todos("SELECT id, login, datavenc, status, CAST(REPLACE(valor, ',', '.') AS DECIMAL(12,2)) AS valor,
                                       usergerou, processamento, datapag, deltitulo, datadel, LEFT(obs, 255) AS obs
                                  FROM sis_lanc WHERE login IN ($in) AND datavenc IS NOT NULL
                                   AND tipo IN " . Calendario::sqlTiposReceita() . ' ORDER BY datavenc, id', $logins) as $r) {
                $r['valor'] = (float) $r['valor'];
                $r['venc'] = substr((string) $r['datavenc'], 0, 10);
                $titulos[self::k($r['login'])][] = $r;
                if ((int) $r['deltitulo'] === 1) {
                    $ids[] = (int) $r['id'];
                }
            }
            $eventos = [];
            foreach (array_chunk($ids, 500) as $lote) {
                foreach (Db::todos('SELECT titulo, acao, data, usuario, ip, motivo FROM tab_pfin_aud_evento
                                     WHERE acao IN (\'exclusao\', \'estorno\') AND titulo IN (' . self::marcas($lote) . ') ORDER BY data', $lote) as $r) {
                    $eventos[(int) $r['titulo']][$r['acao']][] = $r;
                }
            }
            $trocas = [];
            foreach (Db::todos("SELECT cliente, DATE(data) AS dia FROM tab_pfin_aud_evento WHERE acao = 'plano' AND cliente IN ($in)", $logins) as $r) {
                $trocas[self::k($r['cliente'])][] = $r['dia'];
            }
            $logBloq = [];
            foreach (Db::todos("SELECT cliente, acao, data, titulo FROM tab_pfin_aud_evento
                                 WHERE acao IN ('bloqueio', 'desbloq') AND cliente IN ($in) ORDER BY data, acao", $logins) as $r) {
                $logBloq[self::k($r['cliente'])][] = $r;
            }
            $logAtiv = [];
            foreach (Db::todos("SELECT cliente, acao, data FROM tab_pfin_aud_evento
                                 WHERE acao IN ('desativou', 'ativou') AND cliente IN ($in) ORDER BY data, acao DESC", $logins) as $r) {
                $logAtiv[self::k($r['cliente'])][] = $r;
            }
            $ctx['acertos'] = [];
            foreach (Db::tabelaExiste('tab_pfin_acerto_titulo') ? array_chunk($ids, 500) : [] as $lote) {
                foreach (Db::todos('SELECT t.titulo, t.certo, a.criado_em FROM tab_pfin_acerto_titulo t JOIN tab_pfin_acerto a ON a.id = t.acerto_id
                                     WHERE a.substituido_por IS NULL AND t.titulo IN (' . self::marcas($lote) . ')', $lote) as $r) {
                    $ctx['acertos'][(int) $r['titulo']] = $r;
                }
            }
            $ctx['venctos'] = [];
            foreach (Db::tabelaExiste('tab_pfin_troca') ? Db::todos("SELECT t.login, t.tipo, t.ini, t.fim, x.titulo, x.vencimento, x.certo, x.ajuste FROM tab_pfin_troca t
                                 LEFT JOIN tab_pfin_troca_titulo x ON x.troca_id = t.id WHERE t.substituido_por IS NULL AND t.login IN ($in)", $logins) : [] as $r) {
                $ctx['venctos'][self::k($r['login'])][] = $r;
            }
            $antes = [];
            foreach (Db::todos("SELECT id, login, mes, horas, gb, tipo, parecer_id FROM tab_pfin_aud_caso WHERE login IN ($in)", $logins) as $r) {
                $antes[self::k($r['login'])][$r['mes']] = $r;
            }

            foreach ($logins as $login) {
                $bloq = self::bloqueios($logBloq[$login] ?? [], $titulos[$login] ?? [], $clientes[$login] ?? null);
                $inat = self::inativos($logAtiv[$login] ?? [], $desde);
                foreach (array_keys($chaves[$login]) as $mes) {
                    $velho = $antes[$login][$mes] ?? null;
                    $c = self::classificar($login, (string) $mes, $clientes[$login] ?? null, $titulos[$login] ?? [],
                                           $eventos, $trocas[$login] ?? [], $bloq, $inat, $velho, $ctx);
                    if ($c !== null) {
                        self::gravar($c);
                        $total++;
                    } elseif ($velho !== null) {
                        // nao ha mais o que auditar: titulo restaurado ou gerado depois
                        if ($velho['parecer_id'] === null) {
                            Db::exec('DELETE FROM tab_pfin_aud_caso WHERE id = ?', [$velho['id']]);
                        } else {
                            Db::exec("UPDATE tab_pfin_aud_caso SET nivel = 'ok', tipo = 'restaurado', pontos = 0, risco = 0,
                                             atualizado_em = NOW() WHERE id = ?", [$velho['id']]);
                        }
                    }
                }
            }
        }
        return $total;
    }

    /** Classifica um cliente num mes. null = nada a auditar. */
    /**
     * A troca de vencimento registrada explica o titulo (ou o mes) que sumiu? So quando a fatura que o
     * substitui existe e cobra o valor certo, ou quando quem audita dispensou a diferenca.
     */
    private static function trocaExplica(array $trocas, string $venc, ?int $titulo, array $vivos): bool
    {
        foreach ($trocas as $r) {
            $dentro = $venc > $r['ini'] && $venc <= $r['fim'];
            if ($r['tipo'] === 'dispensa') {
                if ($dentro) {
                    return true;
                }
            } elseif (($dentro && (int) $r['ajuste'] === 1) || ($titulo !== null && (int) $r['titulo'] === $titulo)) {
                foreach ($vivos as $t) {
                    if (abs(self::dias((string) $r['vencimento'], $t['venc'])) <= 5 && (float) $t['valor'] >= (float) $r['certo'] - 1) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private static function classificar(string $login, string $mes, ?array $cli, array $titulos, array $eventos,
                                        array $trocas, array $bloq, array $inat, ?array $velho, array $ctx): ?array
    {
        $hoje = $ctx['hoje'];
        $exc = array_values(array_filter($titulos, fn($t) => (int) $t['deltitulo'] === 1 && $t['datadel'] !== null
            && $t['datadel'] >= $ctx['desde'] && substr($t['venc'], 0, 7) === $mes));
        $val = array_values(array_filter($titulos, fn($t) => (int) $t['deltitulo'] === 0));
        $doMes = fn(string $m) => array_values(array_filter($val, fn($t) => substr($t['venc'], 0, 7) === $m));
        $ativo = $cli !== null && $cli['cli_ativado'] === 's';
        $isento = $cli !== null && strtolower((string) $cli['isento']) === 'sim';
        $plano = $cli !== null ? ($ctx['planos'][self::k((string) $cli['plano'])] ?? 0.0) : 0.0;
        $liquido = $cli !== null ? $plano - (float) $cli['desconto'] + (float) $cli['acrescimo'] : 0.0;

        // ------------------------------------------------ mes sem titulo nenhum (geracao)
        if (!$exc) {
            if (!$ativo || $isento || $doMes($mes) || array_filter($titulos, fn($t) => substr($t['venc'], 0, 7) === $mes)) {
                return null;
            }
            $ref = end($titulos) ?: null;
            if ($ref === null) {
                return null;
            }
            $dia = min((int) substr($ref['venc'], 8, 2), (int) (new DateTimeImmutable("$mes-01"))->format('t'));
            $venc = sprintf('%s-%02d', $mes, $dia);
            $valor = $liquido > 0 ? $liquido : $ref['valor'];
            if ($venc > $hoje || self::vizinhoDuplo($doMes, $mes, $venc) || self::somado($val, $venc, $valor, $valor) || self::pacote($val, $venc, $valor)
                || self::trocaExplica($ctx['venctos'][self::k($login)] ?? [], $venc, null, $val)) {
                return null;
            }
            $per = self::periodo($venc, (string) $cli['mesref'], $hoje);
            [$h, $gb] = self::uso($login, $per, $bloq, $velho);
            if ($h === null || $h < $ctx['horas']) {
                return null;
            }
            return self::caso($login, $mes, $cli, $venc, 'nao_gerado', 50, $valor, 0.0, $h, $gb, 0, ['t' => [], 'c' => [], 'b' => []], '', null, [0, 0, 0, 0]);
        }

        // ------------------------------------------------ houve exclusao
        usort($exc, fn($a, $b) => strcmp((string) $a['datadel'], (string) $b['datadel']));
        $ult = $exc[count($exc) - 1];
        $venc = $ult['venc'];
        $valor = max(array_column($exc, 'valor'));
        $det = [];
        $apos = $estorno = false;
        $semMotivo = true;
        $usuario = '';
        foreach ($exc as $t) {
            $x = $eventos[(int) $t['id']]['exclusao'] ?? [];
            $x = $x ? $x[count($x) - 1] : null;
            $est = null;
            foreach ($eventos[(int) $t['id']]['estorno'] ?? [] as $s) {
                if ($s['data'] <= $t['datadel']) {
                    $est = $s;
                }
            }
            $motivo = trim((string) ($x['motivo'] ?? ''));
            $vazio = mb_strlen($motivo) < 3 || ctype_digit($motivo) || isset($ctx['operadores'][self::k($motivo)]);
            $semMotivo = $semMotivo && $vazio;
            $apos = $apos || substr((string) $t['datadel'], 0, 10) >= $t['venc'];
            $estorno = $estorno || ($est !== null && strtotime((string) $t['datadel']) - strtotime((string) $est['data']) <= 172800);
            $usuario = (string) ($x['usuario'] ?? 'sem registro');
            $det[] = ['id' => (int) $t['id'], 'venc' => $t['venc'], 'gerado' => $t['processamento'], 'por' => (string) $t['usergerou'],
                      'excluido' => $t['datadel'], 'usuario' => $usuario, 'valor' => $t['valor'], 'motivo' => $motivo, 'ip' => $x['ip'] ?? null,
                      'estorno' => $est ? $est['data'] : null, 'estorno_por' => $est ? $est['usuario'] : null];
        }

        $cob = $doMes($mes);
        if (!$cob && ($v = self::vizinhoDuplo($doMes, $mes, $venc)) !== null) {
            $cob = [$v];
        }
        $soma = array_sum(array_column($cob, 'valor'));
        $precoPlano = $plano > 0 ? $plano : $valor;
        $vizinho = (bool) array_filter($val, fn($t) => $t['status'] === 'pago' && abs(self::dias($venc, $t['venc'])) <= 45);
        $h = $gb = null;
        $pontos = 0;
        // bloqueado entre o comeco do periodo cobrado e a exclusao: quem ficou cortado nao tinha pago
        $per = self::periodo($venc, (string) ($cli['mesref'] ?? 'ant'), $hoje);
        $janela = [$per[0], max($per[1], strtotime((string) $ult['datadel']))];
        $diasBloq = (int) floor(self::sobreposto($bloq, $janela) / 86400);
        $noPeriodo = self::sobreposto($bloq, $per);
        $volta = self::reativacao($inat, $janela[0], strtotime((string) $ult['datadel']));

        // valor certo calculado pelo servidor: o acerto so explica se o que ficou cobrado chega nele
        $ace = $ctx['acertos'][(int) $ult['id']] ?? null;
        if ($ace !== null && ($cob ? $soma >= (float) $ace['certo'] - 1 : (float) $ace['certo'] < 0.01)) {
            $tipo = 'acerto';
        } elseif (self::trocaExplica($ctx['venctos'][self::k($login)] ?? [], $ult['venc'], (int) $ult['id'], $val)) {
            $tipo = 'troca';
        } elseif ($cob) {
            if ($valor - $soma <= $ctx['dif']) {
                $tipo = 'substituido';
            } elseif (array_filter($cob, fn($t) => preg_match('/dias?\s+de\s+uso/iu', (string) $t['obs']))) {
                $tipo = 'dias_uso';
            } elseif (self::precoExplicado($soma, $liquido, $ctx['planos'], $trocas, $exc)
                || array_filter($cob, fn($t) => preg_match('/descont|instala|cancel/iu', (string) $t['obs']))) {
                $tipo = 'plano';
            } else {
                $tipo = 'menor';
                $pontos = 45;
            }
            [$h, $gb] = $tipo === 'menor' ? self::uso($login, $per, $bloq, $velho) : [null, null];
        } else {
            [$h, $gb] = self::uso($login, $per, $bloq, $velho);
            $parado = $h !== null && $h < $ctx['horas'] && $noPeriodo >= 86400;
            $deslig = $cli !== null && !$ativo ? substr((string) $cli['data_desativacao'], 0, 10) : '';
            // desativado muito depois da exclusao: na epoca o cliente estava ativo, e assim que se julga
            $eraAtivo = $ativo || ($deslig !== '' && $deslig > $venc
                && self::dias(substr((string) $ult['datadel'], 0, 10), $deslig) > self::DIAS_CANCELAMENTO);
            if ($cli === null) {
                $tipo = $h ? 'cli_apagado' : 'cancelado';
                $pontos = $h ? 50 : 0;
            } elseif ($isento) {
                $tipo = 'isento';
            } elseif (self::somado($val, $venc, $precoPlano, $valor)) {
                $tipo = 'somado';
            } elseif (self::pacote($val, $venc, $precoPlano)) {
                $tipo = 'pacote';
            } elseif (!$eraAtivo) {
                if ($deslig === '' || $deslig <= $venc || $venc > $hoje || $h === 0 || $parado) {
                    $tipo = 'cancelado';
                } else {
                    $tipo = 'cancel_div';
                    $pontos = 50;
                }
            } elseif ($venc > $hoje) {
                $tipo = 'futuro';
                $pontos = 40;
            } elseif ($parado) {
                $tipo = 'bloqueado';
            } elseif ($h === 0) {
                $tipo = 'sem_uso';
            } elseif ($h === null && self::retroativo($exc)) {
                $tipo = 'retroativo';
            } elseif (($h === null || $h < $ctx['horas']) && self::sobreposto($inat, $per) >= 0.9 * ($per[1] - $per[0])) {
                $tipo = 'cancelado'; // estava desativado no periodo cobrado
            } elseif ($volta !== null) {
                $tipo = 'reativado';
                $pontos = 45;
            } elseif ($diasBloq >= $ctx['dias_bloq']) {
                $tipo = 'perdao';
                $pontos = 45;
            } else {
                $tipo = 'sem_cobranca';
                $P = self::PONTOS;
                $pontos = $P['base'] + ($h !== null && $h >= $ctx['horas'] ? $P['uso'] : 0) + ($apos ? $P['apos'] : 0)
                        + ($estorno ? $P['estorno'] : 0) + ($semMotivo ? $P['motivo'] : 0) + ($vizinho ? $P['vizinho'] : 0);
                $pontos = min(100, $pontos);
            }
        }
        if (in_array($tipo, ['menor', 'cancel_div', 'perdao', 'reativado', 'cli_apagado'], true)) {
            $pontos += ($estorno ? 15 : 0) + ($apos ? 8 : 0) + ($semMotivo ? 5 : 0);
        }
        $covers = array_map(fn($t) => ['id' => (int) $t['id'], 'venc' => $t['venc'], 'valor' => $t['valor'], 'status' => $t['status']], $cob);
        return self::caso($login, $mes, $cli, $venc, $tipo, $pontos, $valor, $soma, $h, $gb, $diasBloq,
                          ['t' => $det, 'c' => $covers, 'b' => self::recorte($bloq, $janela), 'i' => $volta], $usuario,
                          (string) $ult['datadel'], [$apos, $estorno, $semMotivo, $vizinho]);
    }

    private static function caso(string $login, string $mes, ?array $cli, string $venc, string $tipo, int $pontos, float $valor,
                                 float $soma, ?int $h, ?float $gb, int $diasBloq, array $det, string $usuario, ?string $em, array $sinais): array
    {
        $nivel = self::TIPOS[$tipo][0];
        if ($tipo === 'sem_cobranca' && $pontos >= self::PONTOS_ALTA) {
            $nivel = 'alta';
        }
        return ['login' => $cli['login'] ?? $login, 'mes' => $mes, 'nome' => (string) ($cli['nome'] ?? $login), 'uuid' => $cli['uuid_cliente'] ?? null,
                'ativo' => $cli !== null && $cli['cli_ativado'] === 's' ? 1 : 0, 'vencimento' => $venc, 'nivel' => $nivel, 'tipo' => $tipo,
                'pontos' => $pontos, 'valor' => $valor, 'coberto' => $soma,
                'risco' => $nivel === 'ok' ? 0 : ($tipo === 'menor' ? max(0, $valor - $soma) : $valor),
                'horas' => $h, 'gb' => $gb, 'dias_bloq' => $diasBloq, 'titulos' => count($det['t']), 'usuario' => $usuario, 'excluido_em' => $em,
                'apos_vencer' => (int) $sinais[0], 'estornado' => (int) $sinais[1], 'sem_motivo' => (int) $sinais[2], 'vizinho_pago' => (int) $sinais[3],
                'detalhe' => json_encode($det, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)];
    }

    private static function gravar(array $c): void
    {
        $cols = array_keys($c);
        $upd = implode(', ', array_map(fn($k) => "$k = VALUES($k)", array_diff($cols, ['login', 'mes'])));
        Db::exec('INSERT INTO tab_pfin_aud_caso (' . implode(', ', $cols) . ', atualizado_em) VALUES (' . self::marcas($cols) . ", NOW())
                  ON DUPLICATE KEY UPDATE $upd, atualizado_em = NOW()", array_values($c));
    }

    // ------------------------------------------------------------------ regras auxiliares

    /** Vencimento remanejado: o mes vizinho tem dois titulos, e um deles e o deste mes. */
    private static function vizinhoDuplo(callable $doMes, string $mes, string $venc): ?array
    {
        foreach (['-1', '+1'] as $d) {
            $perto = array_values(array_filter($doMes((new DateTimeImmutable("$mes-01"))->modify("$d month")->format('Y-m')),
                fn($t) => abs(self::dias($venc, $t['venc'])) <= 40));
            if (count($perto) >= 2) {
                return $perto[0];
            }
        }
        return null;
    }

    /**
     * A fatura seguinte veio com o valor do plano mais (quase todo) o valor excluido, ou com
     * exatamente a mensalidade normal do cliente mais o valor excluido.
     */
    private static function somado(array $val, string $venc, float $plano, float $valor): bool
    {
        foreach ($val as $t) {
            $d = self::dias($venc, $t['venc']);
            if ($d <= 0 || $d > 45) {
                continue;
            }
            if ($t['valor'] >= $plano + 0.8 * $valor) {
                return true;
            }
            foreach ($val as $u) {
                if ($valor >= 5 && $u['id'] !== $t['id'] && abs($t['valor'] - $valor - $u['valor']) < 1) {
                    return true;
                }
            }
        }
        return false;
    }

    /** O robo gerou os titulos mais de 30 dias DEPOIS do vencimento: mes antigo recriado na reativacao. */
    private static function retroativo(array $exc): bool
    {
        foreach ($exc as $t) {
            if ($t['usergerou'] !== 'mk-bot' || $t['processamento'] === null || self::dias($t['venc'], substr((string) $t['processamento'], 0, 10)) <= 30) {
                return false;
            }
        }
        return true;
    }

    /** Pagamento adiantado de varios meses num titulo so, a menos de um ano. */
    private static function pacote(array $val, string $venc, float $plano): bool
    {
        foreach ($val as $t) {
            if ($plano > 0 && $t['valor'] >= 2.5 * $plano && abs(self::dias($venc, $t['venc'])) < 370) {
                return true;
            }
        }
        return false;
    }

    /**
     * O valor novo e o que o cadastro do cliente manda cobrar, ou o de um plano, se houve troca de
     * plano perto da exclusao. So "bate com algum plano" nao basta: seria a brecha mais facil.
     */
    private static function precoExplicado(float $soma, float $liquido, array $planos, array $trocas, array $exc): bool
    {
        if ($liquido > 0 && abs($soma - $liquido) < 1) {
            return true;
        }
        if (!array_filter($planos, fn($p) => $p > 0 && abs($soma - $p) < 1)) {
            return false;
        }
        foreach ($exc as $t) {
            foreach ($trocas as $dia) {
                if (abs(self::dias(substr((string) $t['datadel'], 0, 10), $dia)) <= 60) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Periodo que o titulo cobra: o mes ANTES do vencimento no pos-pago (mesref = 'ant'), o mes
     * seguinte nos demais. @return array{0:int,1:int} timestamps
     */
    private static function periodo(string $venc, string $mesref, string $hoje): array
    {
        $v = new DateTimeImmutable($venc);
        [$ini, $fim] = strtolower($mesref) === 'ant' ? [$v->modify('-1 month'), $v] : [$v, $v->modify('+1 month')];
        return [$ini->getTimestamp(), min($fim, (new DateTimeImmutable($hoje))->modify('+1 day'))->getTimestamp()];
    }

    /**
     * Intervalos em que o cliente esteve bloqueado, do log. O MK-AUTH nem sempre registra o
     * desbloqueio: sem ele, o bloqueio termina no que vier primeiro — pagamento do titulo que o
     * causou, ultimo desbloqueio do cadastro, bloqueio seguinte — ou segue aberto se o cadastro
     * ainda diz "bloqueado". @return array<int,array{0:int,1:int}>
     */
    private static function bloqueios(array $log, array $titulos, ?array $cli): array
    {
        $pago = [];
        foreach ($titulos as $t) {
            if ($t['status'] === 'pago' && $t['datapag'] !== null) {
                $pago[(int) $t['id']] = strtotime((string) $t['datapag']);
            }
        }
        $saida = [];
        foreach ($log as $i => $e) {
            if ($e['acao'] !== 'bloqueio') {
                continue;
            }
            $a = strtotime((string) $e['data']);
            $prox = $log[$i + 1] ?? null;
            if ($prox !== null && $prox['acao'] === 'desbloq') {
                $b = strtotime((string) $prox['data']);
            } else {
                $c = [];
                if ($prox !== null) {
                    $c[] = strtotime((string) $prox['data']);
                }
                if (isset($pago[(int) $e['titulo']]) && $pago[(int) $e['titulo']] > $a) {
                    $c[] = $pago[(int) $e['titulo']];
                }
                $d = $cli !== null ? strtotime((string) $cli['data_desbloq']) : false;
                if ($d !== false && $d > $a) {
                    $c[] = $d;
                }
                if (!$c && ($cli === null || $cli['bloqueado'] !== 'sim')) {
                    continue; // liberado sem registro de quando: melhor nao afirmar que ficou bloqueado
                }
                $b = $c ? min($c) : PHP_INT_MAX;
            }
            if ($b > $a) {
                $saida[] = [$a, $b];
            }
        }
        return $saida;
    }

    /**
     * Intervalos em que o cliente esteve desativado e depois voltou, do log. Reativacao sem
     * desativacao antes dela: aconteceu antes de o log comecar, e conta a partir de $desde.
     * @return array<int,array{0:int,1:int,2:bool}> inicio, fim, inicio conhecido
     */
    private static function inativos(array $log, string $desde): array
    {
        $saida = [];
        $a = null;
        foreach ($log as $e) {
            if ($e['acao'] === 'desativou') {
                $a = $a ?? strtotime((string) $e['data']);
                continue;
            }
            $b = strtotime((string) $e['data']);
            $ini = $a ?? ($saida ? null : strtotime($desde));
            if ($ini !== null && $b > $ini) {
                $saida[] = [$ini, $b, $a !== null];
            }
            $a = null;
        }
        return $saida;
    }

    /**
     * A divida e de antes da desativacao e foi apagada com o cliente fora ou ate 30 dias depois da
     * volta. Desativar e reativar em seguida nao explica nada: exige DIAS_INATIVO.
     */
    private static function reativacao(array $inat, int $ini, int $exclusao): ?array
    {
        foreach ($inat as [$a, $b, $sabido]) {
            if ($b - $a >= self::DIAS_INATIVO * 86400 && $b > $ini && $exclusao >= $a && $exclusao <= $b + self::DIAS_CANCELAMENTO * 86400) {
                return ['de' => date('Y-m-d H:i:s', $a), 'ate' => date('Y-m-d H:i:s', $b), 'dias' => intdiv($b - $a, 86400), 'sabido' => $sabido];
            }
        }
        return null;
    }

    /**
     * Intervalos em que o cliente ficou sem acesso (bloqueado ou desativado), do log e do cadastro de
     * agora. Fim PHP_INT_MAX = continua. @return array<int,array{0:int,1:int,2:string}>
     */
    public static function semAcesso(string $login): array
    {
        $cli = Db::um('SELECT bloqueado, data_bloq, data_desbloq, cli_ativado, data_desativacao FROM sis_cliente WHERE login = ?', [$login]);
        $saida = [];
        foreach (self::bloqueiosDe($login, $cli) as [$a, $b]) {
            $saida[] = [$a, $b, 'bloqueado'];
        }
        // o log e lido de hora em hora: o bloqueio de agora vem do cadastro
        $db = $cli !== null && $cli['bloqueado'] === 'sim' ? strtotime((string) $cli['data_bloq']) : false;
        if ($db !== false) {
            $saida[] = [$db, PHP_INT_MAX, 'bloqueado'];
        }
        $desde = self::desde();
        if ($desde !== null) {
            foreach (self::inativos(Db::todos("SELECT acao, data FROM tab_pfin_aud_evento WHERE acao IN ('desativou', 'ativou') AND cliente = ? ORDER BY data, acao DESC", [$login]), $desde) as [$a, $b]) {
                $saida[] = [$a, $b, 'desativado'];
            }
        }
        $dd = $cli !== null && $cli['cli_ativado'] !== 's' ? strtotime((string) $cli['data_desativacao']) : false;
        if ($dd !== false) {
            $saida[] = [$dd, PHP_INT_MAX, 'desativado'];
        }
        return $saida;
    }

    private static function bloqueiosDe(string $login, ?array $cli): array
    {
        $log = Db::todos("SELECT acao, data, titulo FROM tab_pfin_aud_evento WHERE acao IN ('bloqueio', 'desbloq') AND cliente = ? ORDER BY data, acao", [$login]);
        $ids = array_values(array_unique(array_filter(array_map('intval', array_column($log, 'titulo')))));
        $tit = $ids ? Db::todos('SELECT id, status, datapag FROM sis_lanc WHERE id IN (' . self::marcas($ids) . ')', $ids) : [];
        return self::bloqueios($log, $tit, $cli);
    }

    /** Dias bloqueado em cada mes pedido ("AAAA-MM"), para a faixa da tela. @return array<string,int> */
    public static function diasBloqueados(string $login, array $meses): array
    {
        $ints = self::bloqueiosDe($login, Db::um('SELECT bloqueado, data_desbloq FROM sis_cliente WHERE login = ?', [$login]));
        $fim = strtotime(Calendario::hoje() . ' +1 day');
        $saida = [];
        foreach ($meses as $m) {
            $saida[$m] = (int) round(self::sobreposto($ints, [strtotime("$m-01"), min($fim, strtotime("$m-01 +1 month"))]) / 86400);
        }
        return $saida;
    }

    /** Segundos dos intervalos (sem sobreposicao entre si) dentro da janela. */
    private static function sobreposto(array $ints, array $janela): int
    {
        $s = 0;
        foreach ($ints as [$a, $b]) {
            $s += max(0, min($b, $janela[1]) - max($a, $janela[0]));
        }
        return $s;
    }

    /** Bloqueios que tocam a janela, para o historico do caso. */
    private static function recorte(array $ints, array $janela): array
    {
        $saida = [];
        foreach ($ints as [$a, $b]) {
            if ($b > $janela[0] && $a < $janela[1]) {
                $saida[] = ['de' => date('Y-m-d H:i:s', $a), 'ate' => $b === PHP_INT_MAX ? null : date('Y-m-d H:i:s', $b)];
            }
        }
        return $saida;
    }

    /**
     * Horas conectadas SEM bloqueio e GB baixados no periodo. Sessoes sobrepostas contam uma vez.
     * [null, null] = o radacct nao cobre o periodo, entao nada se afirma sobre uso; se o caso ja
     * tinha medicao, ela fica: limpar o radacct nao pode inocentar um caso antigo.
     *
     * @return array{0:?int,1:?float}
     */
    private static function uso(string $login, array $per, array $bloq, ?array $velho): array
    {
        [$i, $f] = $per;
        [$radDe, $radAte] = self::faixaRadacct();
        if ($radDe === null || $f <= $i || $radDe > $i || $radAte < $f - 86400 * 3) {
            return $velho !== null && $velho['horas'] !== null ? [(int) $velho['horas'], (float) $velho['gb']] : [null, null];
        }
        // fim real = inicio + duracao: sessao sem acctstoptime (queda do NAS) nao vira "conectado ate hoje"
        $rows = Db::todos(
            'SELECT acctstarttime AS a, IFNULL(acctsessiontime, 0) AS s, IFNULL(acctoutputoctets, 0) AS o
               FROM radacct WHERE username = ? AND acctstarttime < ?
                AND acctstarttime + INTERVAL IFNULL(acctsessiontime, 0) SECOND > ?
              ORDER BY acctstarttime', [$login, date('Y-m-d H:i:s', $f), date('Y-m-d H:i:s', $i)]);
        $seg = 0;
        $bytes = 0.0;
        $ate = $i;
        foreach ($rows as $r) {
            $ini = strtotime((string) $r['a']);
            $a = max($ini, $i);
            $b = min($ini + (int) $r['s'], $f);
            if ((int) $r['s'] > 0) {
                $bytes += (float) $r['o'] * max(0, $b - $a) / (int) $r['s'];
            }
            $a = max($a, $ate);
            if ($b > $a) {
                $seg += ($b - $a) - self::sobreposto($bloq, [$a, $b]);
                $ate = $b;
            }
        }
        return [(int) round($seg / 3600), round($bytes / 1e9, 1)];
    }

    /** @return array{0:?int,1:?int} primeira e ultima sessao do radacct (timestamps) */
    private static function faixaRadacct(): array
    {
        if (self::$faixaRad === null) {
            $r = Db::tabelaExiste('radacct')
                ? Db::um("SELECT MIN(acctstarttime) AS a, MAX(acctstarttime) AS b FROM radacct WHERE acctstarttime > '2000-01-01'")
                : null;
            self::$faixaRad = [isset($r['a']) ? strtotime($r['a']) : null, isset($r['b']) ? strtotime($r['b']) : null];
        }
        return self::$faixaRad;
    }

    /**
     * Clientes ativos com algum mes sem titulo NENHUM, nem excluido. So levanta candidatos: quem
     * decide e classificar(), com o uso e os titulos vizinhos.
     * @return array<string,array<string,true>>
     */
    private static function semTitulo(string $mesDe): array
    {
        $ate = substr(Calendario::hoje(), 0, 7);
        $meses = [];
        for ($m = new DateTimeImmutable("$mesDe-01"); $m->format('Y-m') <= $ate; $m = $m->modify('+1 month')) {
            $meses[] = $m->format('Y-m');
        }
        $tipos = Calendario::sqlTiposReceita();
        $tem = [];
        foreach (Db::todos("SELECT DISTINCT login, DATE_FORMAT(datavenc, '%Y-%m') AS mes FROM sis_lanc
                             WHERE datavenc >= ? AND datavenc < ? + INTERVAL 1 MONTH AND tipo IN $tipos", ["$mesDe-01", "$ate-01"]) as $r) {
            $tem[self::k($r['login'])][$r['mes']] = true;
        }
        $primeiro = [];
        foreach (Db::todos("SELECT login, DATE_FORMAT(MIN(datavenc), '%Y-%m') AS mes FROM sis_lanc WHERE datavenc IS NOT NULL AND tipo IN $tipos GROUP BY login") as $r) {
            $primeiro[self::k($r['login'])] = $r['mes'];
        }
        $saida = [];
        foreach (Db::todos("SELECT login FROM sis_cliente WHERE cli_ativado = 's' AND isento <> 'sim'") as $r) {
            $l = self::k($r['login']);
            foreach ($meses as $m) {
                if (isset($primeiro[$l]) && $primeiro[$l] < $m && !isset($tem[$l][$m])) {
                    $saida[$l][$m] = true;
                }
            }
        }
        return $saida;
    }

    // ------------------------------------------------------------------ pareceres

    /** Leva o parecer que vale hoje para cada caso (o proprio, ou o recorrente do cliente). */
    public static function aplicarPareceres(): void
    {
        Db::transacao(function () {
            Db::exec('UPDATE tab_pfin_aud_caso c
                        LEFT JOIN (SELECT caso_id, MAX(id) AS id FROM tab_pfin_aud_parecer GROUP BY caso_id) u ON u.caso_id = c.id
                        LEFT JOIN tab_pfin_aud_parecer p ON p.id = u.id AND (c.excluido_em IS NULL OR p.criado_em >= c.excluido_em) AND p.tipo = c.tipo
                         SET c.parecer = p.status, c.parecer_id = p.id');
            Db::exec("UPDATE tab_pfin_aud_caso c
                        JOIN (SELECT p.login, MIN(p.valor_min) AS valor_min, MAX(p.id) AS id
                                FROM tab_pfin_aud_parecer p
                                JOIN (SELECT MAX(id) AS id FROM tab_pfin_aud_parecer GROUP BY caso_id) u ON u.id = p.id
                               WHERE p.recorrente = 1 AND p.status = 'justificado' GROUP BY p.login) r ON r.login = c.login
                         SET c.parecer = 'justificado', c.parecer_id = r.id
                       WHERE c.parecer_id IS NULL AND c.tipo = 'menor' AND c.coberto >= r.valor_min");
        });
    }

    // ------------------------------------------------------------------ miudezas

    /** Login como chave: o MK-AUTH compara sem diferenciar maiuscula. */
    private static function k(string $s): string
    {
        return mb_strtolower(trim($s));
    }

    private static function dias(string $a, string $b): int
    {
        return (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->format('%r%a');
    }

    private static function marcas(array $x): string
    {
        return implode(',', array_fill(0, count($x), '?'));
    }
}
