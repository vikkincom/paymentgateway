# Checkout com cripto

Para testar na Nile, configure um contrato TRC-20 de teste com seis casas decimais e adicione dois endereços novos controlados pela loja. Em **Controles da loja**, selecione a rede de testes Nile. Execute o agendador com `php artisan schedule:work`.

Emita duas faturas com o mesmo valor. Cada uma recebe um endereço exclusivo. Escaneie o QR da primeira e confira rede, contrato e total antes de pagar com tokens de teste. O QR contém o endereço. O valor deve ser informado na carteira.

Após a confirmação, só a primeira fatura deve aparecer como paga. Execute `php artisan gateway:monitor` novamente e confira que a transferência aparece uma única vez.

[Referência técnica completa em inglês](/docs/crypto-checkout?full=1)

## Bitcoin, Ether, USDC e cartão

Em **Faturas por moeda**, escolha BTC na Signet, ETH ou USDC na Sepolia ou cartão de teste em USD, BRL, EUR e INR. A prévia dispensa endereços e credenciais. O administrador habilita cada meio e cadastra endereços públicos distintos por loja. Na rede de teste, informe o hash após transferir o total exato. Para cartão, use o checkout de teste da loja. A confirmação vem do monitor. [Configuração técnica completa](/docs/crypto-checkout?full=1).
