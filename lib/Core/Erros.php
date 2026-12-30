<?php
/**
 * painel_financeiro :: catalogo de codigos de erro estaveis.
 *
 * O codigo e contrato: interface, logs e testes dependem dele, nunca do texto.
 * A mensagem e a que o USUARIO ve — sem SQL, sem nome de tabela, sem senha, sem stack trace.
 */
final class Erros
{
    public const MENSAGENS = [
        // Sessao e acesso
        'PF-AUTH-001' => 'Sessão expirada.',
        'PF-AUTH-002' => 'Você não tem permissão para esta operação.',
        'PF-AUTH-003' => 'Requisição inválida (token de segurança).',
        'PF-AUTH-004' => 'O administrador do addon já foi definido.',
        'PF-AUTH-005' => 'O addon precisa ter ao menos um administrador.',
        'PF-AUTH-006' => 'Login não encontrado entre os usuários do MK-AUTH.',

        // Validacao de entrada
        'PF-VAL-001' => 'Mês de referência inválido (use AAAA-MM).',
        'PF-VAL-002' => 'Data inválida (use AAAA-MM-DD).',
        'PF-VAL-005' => 'Login inválido.',
        'PF-VAL-007' => 'Valor numérico fora da faixa permitida.',
        'PF-VAL-008' => 'Campo obrigatório não preenchido.',
        'PF-VAL-009' => 'Texto contém caracteres não permitidos.',
        'PF-VAL-010' => 'Filtro desconhecido.',
        'PF-VAL-011' => 'Lista de faixas inválida: use números crescentes separados por vírgula (ex.: 5,15,30,60,90).',
        'PF-VAL-012' => 'Lista inválida: use palavras separadas por vírgula.',

        // Configuracao
        'PF-CFG-001' => 'Configuração desconhecida.',
        'PF-CFG-002' => 'Esta configuração é interna e não pode ser alterada pela interface.',

        // Agregador
        'PF-AGR-001' => 'O processamento dos indicadores já está rodando. Aguarde terminar.',
        'PF-AGR-002' => 'O processamento dos indicadores falhou. Veja o log do addon.',

        // Auditoria de boletos
        'PF-AUD-001' => 'Caso não encontrado. A lista pode ter mudado: atualize a tela.',
        'PF-AUD-002' => 'Este caso já está justificado pelas regras e não precisa de parecer.',

        // Acerto de bloqueio
        'PF-ACE-001' => 'Cliente não encontrado.',
        'PF-ACE-002' => 'Não há o que acertar: nenhum título muda de valor com os bloqueios deste cliente.',
        'PF-ACE-003' => 'A volta pode ser marcada para no máximo 7 dias à frente.',
        'PF-ACE-004' => 'A volta não pode ser antes do dia em que o cliente foi bloqueado.',
        'PF-ACE-005' => 'Acerto não encontrado.',

        // Troca de vencimento
        'PF-TRO-001' => 'Escolha um dos dias de vencimento cadastrados no MK-AUTH, diferente do atual.',
        'PF-TRO-002' => 'A conta mudou desde que você abriu a tela. Calcule de novo antes de registrar.',
        'PF-TRO-003' => 'Não há diferença a resolver, ou o cliente não tem fatura em aberto para receber o ajuste.',
        'PF-TRO-004' => 'Escreva o motivo da dispensa.',
        'PF-TRO-005' => 'Troca não encontrada.',
        'PF-TRO-006' => 'Só quem tem o papel Auditoria pode dispensar a diferença.',

        // Sistema
        'PF-SYS-001' => 'Erro interno. A ocorrência foi registrada no log do addon.',
        'PF-SYS-002' => 'Valor inválido.',
        'PF-SYS-003' => 'Operação desconhecida.',
        'PF-SYS-004' => 'Método HTTP não permitido para esta operação.',
        'PF-SYS-005' => 'O addon não encontrou a configuração de acesso ao banco. Rode o instalador.',
        'PF-SYS-006' => 'O banco do addon não está instalado. Rode o instalador.',
        'PF-SYS-007' => 'A consulta demorou demais e foi interrompida. Tente um filtro menor.',
    ];

    public static function mensagem(string $code): string
    {
        return self::MENSAGENS[$code] ?? 'Erro.';
    }

    public static function existe(string $code): bool
    {
        return isset(self::MENSAGENS[$code]);
    }
}
