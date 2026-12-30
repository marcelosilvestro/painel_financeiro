# Changelog

## 0.7.0 — 30/12/2026

- **Troca de vencimento (tela nova).** O atendente busca o cliente, escolhe o novo dia (os que estão
  ligados nas Opções do MK-AUTH) e vê quanto fica a próxima fatura, para mais ou para menos. São três
  formas de começar: já na próxima, pulando um mês ou mantendo a próxima e trocando depois. Mostra o que
  mudar em cada título, a mensagem para o cliente e o demonstrativo em PDF.
- **Trocas já feitas com valor errado:** lista os clientes dos últimos 6 meses em que faltou ou sobrou
  cobrança, com o ajuste a fazer na fatura em aberto. Quem tem o papel Auditoria pode dispensar.
- **Registrar troca:** o addon confere os títulos depois e avisa se o valor pago for diferente. A
  Auditoria aceita a exclusão explicada pela troca só quando a fatura corrigida existe.
- O papel "Acerto de bloqueio" agora se chama "Acertos" e libera as duas telas (bloqueio e vencimento).
- PDF: o endereço do servidor não sai mais no rodapé da folha.

## 0.6.0 — 30/12/2026

- **Acerto de bloqueio (tela nova).** O atendente busca o cliente que ficou um tempo bloqueado (ou
  desativado) e vê quanto cobrar: só os dias que ele usou antes do corte e depois da volta, fatura por
  fatura, com o que fazer em cada título e a mensagem pronta para enviar.
- **Demonstrativo em PDF** para o cliente que pedir a conta.
- **Registrar acerto:** guarda quem fez e o valor certo. A Auditoria deixa de acusar as exclusões
  previstas no acerto, e a Visão Geral avisa quando o valor pago for diferente.
- **Permissão nova "Acerto de bloqueio":** libera só esta tela, sem mostrar os outros números.
- Configurações: dias seguidos de bloqueio que dão desconto (10) e multa e juros (desligados).

## 0.5.1 — 30/12/2026

- Auditoria: cliente que ficou 30 dias ou mais desativado e teve a dívida antiga apagada na volta sai das
  suspeitas e vai para "A revisar" como "Dívida apagada na reativação". O caso mostra quando ele saiu e voltou.
- Auditoria: mês em que o cliente estava desativado e não usou a internet fica justificado.
- Depois de atualizar, use **Configurações › Processar agora** para reclassificar (ou espere a madrugada).

## 0.5.0 — 30/12/2026

- **Auditoria de boletos (tela nova).** Lê o log do MK-AUTH e mostra quem excluiu cada título, separando
  as exclusões com explicação (outro título cobre o mês, troca de plano, dias de uso, cancelamento,
  cliente bloqueado) das que deixaram o cliente usando a internet sem cobrança. Filtros por data,
  cliente, número do título, atendente e classificação.
- O tempo bloqueado é descontado do uso. Dívida excluída depois de 10 dias ou mais de bloqueio entra
  em "A revisar" como possível perdão, não como suspeita.
- **Parecer:** justificar, marcar em apuração ou confirmar irregularidade, com texto obrigatório. O
  desconto combinado pode ser justificado uma vez e vale para os meses seguintes, enquanto o valor
  não baixar.
- **Permissão nova "Auditoria":** a tela e o alerta só aparecem para quem tem o papel (e para o
  administrador do addon).
- Visão Geral: alerta quando houver suspeita sem parecer.
- Configurações: horas de uso, dias de bloqueio e diferença de valor usados pelas regras.

## 0.4.3 — 07/10/2026

- Agenda: o corte realizado ganha o vermelho claro e a projeção de corte, o vermelho sólido.
- Agenda: o card "Cortados hoje" não passa mais pelo cache — vinha zerado logo depois de atualizar
  a versão e podia atrasar até o cache vencer.

## 0.4.2 — 07/10/2026

- **Agenda: corte realizado.** Até hoje, o calendário e o card "Cortados hoje" mostram quem o MK-AUTH
  cortou de verdade: quantos, quantos já foram religados e a lista com hora do corte e do religamento.
  Antes, depois que o corte rodava, a agenda mostrava "0 serão cortados", porque quem já foi cortado
  sai dos candidatos. Dias futuros seguem com a projeção.
- O cron de 10 minutos passa a ler também os bloqueios novos do log, e o corte do dia aparece logo.
- Religamento sem registro no log (o MK-AUTH nem sempre registra) vem do estado atual do cliente.
- **Carteira: bloqueios por mês corrigidos.** Cada corte do log conta (antes, um corte religado sem
  registro no log travava o cliente como "bloqueado" e os cortes seguintes não contavam: setembro/2026
  mostrava 29 em vez de 166). O tempo bloqueado usa só religamentos de hora conhecida.

## 0.4.1 — 06/10/2026

- Assinatura do autor no canto inferior direito de todas as telas.

## 0.4.0 — 06/10/2026

Primeira versão pública.

- **Visão Geral:** recebido do previsto, em atraso, pago em dia (safra madura), bloqueados e
  recuperação de crédito; curva de recebimento do mês; atraso por faixa; safras de 12 meses com
  inadimplência D+30/D+90; alertas (bloqueado sem dívida, corte vencido sem bloqueio, títulos
  gerados após a desativação, processamento atrasado, guardião de feriado).
- **Inadimplência:** lista paginada com filtros, concentração por grupo, distribuição dos dias de
  atraso com o dia do corte e exportação CSV auditada.
- **Recebimentos:** o que entrou no mês (vs. mês anterior e mesmo mês do ano passado), juros e
  descontos, o que falta entrar, recebido por dia e por forma, 12 meses com o previsto e quem deu
  a baixa (retorno bancário × operadores).
- **Carteira:** clientes ativos, MRR, ARPU, churn, entradas × saídas, primeira fatura dos novos,
  bloqueios e desbloqueios, MRR por plano e recuperação de crédito por ano de desativação.
- **Agenda (só consulta):** calendário do mês de cobrança com vencimentos e % pago, avisos com
  entregues e falhas, cortes previstos pela regra real do MK-AUTH (nos próximos 7 dias, quantos
  serão cortados de verdade) e conflito de corte em feriado.
- **Guardião de feriado do corte:** em dia de feriado desliga o `auto_corte` do MK-AUTH e religa
  no dia seguinte, quando o corte (cumulativo) pega quem ficou para trás. Vem desligado; cron de
  5 minutos, auditoria e alertas. É a única escrita do addon numa tabela do MK-AUTH.
- Feriados lidos da tabela compartilhada `tab_feriados` (addon Calendário de Feriados).
- Processamento noturno em tabelas de fato próprias e cron de 10 minutos para o caixa do dia;
  testado com 30 mil clientes e 1,7 milhão de títulos.
- Papéis (ver, ver nomes, exportar, administrador), CSRF, auditoria, instalador, empacotador,
  workflow de release e suíte de testes com base sintética.
