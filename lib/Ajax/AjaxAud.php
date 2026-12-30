<?php
/**
 * painel_financeiro :: tela Auditoria (exclusao e geracao de boletos).
 */
final class AjaxAud
{
    public static function estado(array $e): array
    {
        return AudBoleto::estado();
    }

    public static function resumo(array $e): array
    {
        return AudBoleto::resumo(AudBoleto::filtros($e));
    }

    public static function lista(array $e): array
    {
        return AudBoleto::lista(AudBoleto::filtros($e), Validar::umDe($e['nivel'] ?? '', AudBoleto::NIVEIS, 'alta'),
            Validar::inteiroOpc($e['pagina'] ?? null, 1, 100000, 1));
    }

    public static function caso(array $e): array
    {
        return AudBoleto::caso(Validar::inteiro($e['id'] ?? '', 1, 4294967295));
    }

    public static function parecer(array $e): array
    {
        return AudBoleto::parecer(
            Validar::inteiro($e['id'] ?? '', 1, 4294967295),
            Validar::umDe($e['status'] ?? '', AudBoleto::STATUS),
            Validar::texto($e['texto'] ?? '', 500, true),
            Validar::bool($e['recorrente'] ?? false),
            Permissao::login());
    }
}
