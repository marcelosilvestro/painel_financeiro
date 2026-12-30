<?php
/**
 * painel_financeiro :: tela Troca de vencimento.
 */
final class AjaxTroca
{
    /** Parametros da conta, iguais no calculo, no registro e no PDF. */
    public static function entrada(array $e): array
    {
        return [
            Validar::texto($e['login'] ?? '', 64, true),
            trim((string) ($e['novo'] ?? '')) === '' ? null : Validar::inteiro($e['novo'], 1, 31),
            trim((string) ($e['opcao'] ?? '')) === '' ? null : Validar::umDe($e['opcao'], Troca::OPCOES),
        ];
    }

    public static function inicio(array $e): array
    {
        return ['erradas' => Troca::erradas(), 'registradas' => Troca::registradas(), 'pode_dispensar' => Permissao::tem('auditoria')];
    }

    public static function calcular(array $e): array
    {
        $r = Troca::calcular(...self::entrada($e));
        $r['anteriores'] = Troca::registradas(5, $r['cliente']['login']);
        return $r;
    }

    public static function ver(array $e): array
    {
        return Troca::ver(Validar::inteiro($e['id'] ?? '', 1, 4294967295));
    }

    public static function registrar(array $e): array
    {
        [$login, $novo, $opcao] = self::entrada($e);
        if ($novo === null || $opcao === null) {
            throw new PfErro('PF-VAL-008');
        }
        return Troca::registrar($login, $novo, $opcao, Permissao::login());
    }

    /** Dispensar uma cobranca justifica a exclusao na Auditoria: so quem audita pode. */
    public static function resolver(array $e): array
    {
        $disp = Validar::bool($e['dispensar'] ?? false);
        if ($disp && !Permissao::tem('auditoria')) {
            throw new PfErro('PF-TRO-006', [], null, 403);
        }
        return Troca::resolver(Validar::texto($e['login'] ?? '', 64, true), $disp, Validar::texto($e['motivo'] ?? '', 300), Permissao::login());
    }
}
