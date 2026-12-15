---
name: agt-invoicing
description: Requisitos e regras para o módulo Billing (facturação electrónica AGT, Angola) — imutabilidade, séries, numeração, assinatura/hash, notas de crédito, IVA, SAF-T (AO). Carregar antes de especificar, implementar ou rever qualquer código de facturação, documentos fiscais ou impostos.
---

# Facturação electrónica AGT — guia de engenharia

> ⚠️ Este guia resume princípios técnicos conhecidos. **Não é fonte legal.** Cada requisito marcado `[validar]` tem de ser confirmado na documentação oficial da AGT (especificações técnicas de certificação e de facturação electrónica em vigor) ou com consultor fiscal, e a fonte registada na especificação `docs/specifications/billing/`. Ver ADR 007.

## Decisão do projecto (ADR 007)

- Módulo próprio `Billing`, construído para certificação AGT.
- **Produção só após certificação.** Feature flag `billing.agt_enabled` desligada por defeito; até lá apenas documentos não fiscais claramente identificados.
- Outros módulos emitem documentos **apenas** via `InvoicingService` / Actions do Billing.

## Princípios técnicos não negociáveis

1. **Imutabilidade:** documento emitido nunca é editado nem apagado (sem `update`/`delete` em linhas e cabeçalhos emitidos; sem soft delete). Correcções por nota de crédito / anulação com motivo registado. `[validar tipos de documento e regras de anulação]`
2. **Numeração:** sequencial, sem saltos, por tipo de documento + série + ano/exercício. Atribuída dentro de transacção com lock na série. `[validar formato do número]`
3. **Encadeamento/assinatura:** cada documento assinado criptograficamente, encadeado com o hash do documento anterior da mesma série. Chave privada fora do repositório e da BD aplicacional (ficheiro/secret do servidor). `[validar algoritmo, campos assinados e formato]`
4. **Data/hora do sistema:** registada no servidor, monotónica por série; não aceitar datas retroactivas fora das regras. `[validar]`
5. **Snapshot:** o documento guarda cópia dos dados do cliente, artigos, preços e taxas no momento da emissão — nunca referências vivas para apresentação.
6. **Impostos:** taxas de IVA e motivos de isenção parametrizados por vigência (tabela, não constantes). Taxa geral referida actualmente como 14%, com taxas reduzidas em regimes específicos `[validar taxas e códigos de isenção em vigor]`. Dinheiro conforme ADR 006; regra de arredondamento `[validar]`.
7. **Comunicação electrónica com a AGT:** via Job em fila, idempotente, com retries e registo de cada pedido/resposta; estado do documento reflecte a comunicação. Integração isolada em `Billing/Infrastructure`. `[validar API, prazos e contingência offline]`
8. **SAF-T (AO):** exportação XML por período conforme o schema oficial. `[validar versão do schema]`
9. **Auditoria:** todas as operações registadas (emissão, impressão/segunda via, anulação, exportação, alteração de séries).
10. **Representação impressa/PDF:** menções obrigatórias (NIF emitente/adquirente, identificação do software certificado, excerto do hash, etc.). `[validar lista]`

## Checklist de revisão

- [ ] Nenhum caminho de código altera/apaga documento emitido
- [ ] Numeração atribuída em transacção com lock, testada com concorrência
- [ ] Assinatura e encadeamento testados (incl. verificação da cadeia)
- [ ] Taxas lidas da tabela por data de vigência
- [ ] Feature flag respeitada
- [ ] Testes cobrem nota de crédito, anulação, multi-série e SAF-T
