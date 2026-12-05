# API e WooCommerce

Crie uma chave na seção **Integrações** da loja. Guarde a chave e o segredo de assinatura no servidor da loja. Use `POST /api/v1/invoices` com autenticação Bearer, uma chave UUID em `Idempotency-Key` e o identificador do pedido em `external_order`. Para cotar em outra moeda, envie `price_currency` e um valor decimal em `amount`.

Na resposta e no evento assinado, `amount` é o subtotal em USDT; `total_due` é o valor a pagar com a tarifa do cliente. Uma repetição do pedido original mantém os valores originais.

No WooCommerce, use o plugin fornecido, uma loja em USDT e o checkout clássico. Configure a URL HTTPS, o segredo e a rede. O teste de aceitação exige confirmar um pedido após a recuperação de uma falha de entrega, sem duplicar a baixa.

[Referência técnica completa em inglês](/docs/store-integration?full=1)
