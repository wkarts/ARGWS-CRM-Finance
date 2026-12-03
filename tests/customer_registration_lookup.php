<?php
define('BASEPATH', __DIR__);
require __DIR__ . '/../application/services/CustomerRegistrationLookup.php';
function check($ok) { if (!$ok) { throw new RuntimeException('Falha na consulta cadastral'); } }
$result = CustomerRegistrationLookup::lookup('cnpj', '04.252.011/0001-10', function ($url) {
    check($url === 'https://www.receitaws.com.br/v1/cnpj/04252011000110');
    return ['cnpj' => '04.252.011/0001-10', 'nome' => 'Empresa', 'numero' => '75', 'foo' => 'fora'];
});
check($result === ['company' => 'Empresa', 'address_number' => '75']);
$result = CustomerRegistrationLookup::lookup('cep', '44570-000', static fn() => ['cep' => '44570-000', 'localidade' => 'Cidade', 'uf' => 'BA']);
check($result['city'] === 'Cidade' && $result['state'] === 'BA' && !isset($result['billing_city']));
foreach ([['cnpj','00000000000000'], ['cep','44570'], ['cnpj','04.252.011/0001-11'], ['cep','44570-000']] as [$kind,$value]) {
    try {
        CustomerRegistrationLookup::lookup($kind, $value, static fn() => ['cep' => '01001-000']);
    } catch (InvalidArgumentException | RuntimeException $e) { continue; }
    throw new LogicException('Entrada ou resposta divergente aceita');
}
echo "Consultas cadastrais de cliente verificadas.\n";
