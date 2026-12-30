<?php
/**
 * painel_financeiro :: tela Acerto de bloqueio.
 */
final class AjaxAcerto
{
    /** Parametros da conta, iguais no calculo, no registro e no PDF. */
    public static function entrada(array $e): array
    {
        $fora = trim((string) ($e['fora'] ?? ''));
        return [
            Validar::texto($e['login'] ?? '', 64, true),
            trim((string) ($e['volta'] ?? '')) === '' ? null : Validar::data($e['volta']),
            Validar::bool($e['juros'] ?? false),
            $fora === '' ? [] : array_map(fn($x) => Validar::inteiro($x, 1, 4294967295), array_slice(explode(',', $fora), 0, 200)),
        ];
    }

    public static function inicio(array $e): array
    {
        return ['minimo' => Config::int('acerto_dias_min'), 'juros' => Config::ligado('acerto_juros'), 'hoje' => Calendario::hoje(),
                'fila' => Acerto::fila(), 'registrados' => Acerto::registrados()];
    }

    public static function buscar(array $e): array
    {
        return ['clientes' => Acerto::buscar(Validar::texto($e['q'] ?? '', 60))];
    }

    public static function calcular(array $e): array
    {
        [$login, $volta, $juros, $fora] = self::entrada($e);
        $r = Acerto::calcular($login, $volta, $juros, $fora);
        $r['anteriores'] = Acerto::registrados(5, $r['cliente']['login']);
        return $r;
    }

    public static function ver(array $e): array
    {
        return Acerto::ver(Validar::inteiro($e['id'] ?? '', 1, 4294967295));
    }

    public static function registrar(array $e): array
    {
        [$login, $volta, $juros, $fora] = self::entrada($e);
        return Acerto::registrar($login, $volta, $juros, $fora, Permissao::login());
    }
}
