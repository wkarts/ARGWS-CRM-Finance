# Wildcard por empresa no CloudPanel ou Nginx

O modelo abaixo usa um wildcard DNS e um certificado Let's Encrypt por domínio base. Cada nova empresa recebe seu endereço pelo Multiempresa. O servidor não precisa de um novo vhost, registro DNS ou certificado por empresa.

## Preparar o domínio base

Neste exemplo, a central fica em `portal.exemplo.com`. As empresas usam nomes como `alfa-grupo.crm.exemplo.com` e `beta-grupo.crm.exemplo.com`.

1. Publique `*.crm.exemplo.com` no DNS. Use A/AAAA para o servidor ou CNAME para seu endereço de origem. Com certificado Let's Encrypt servido diretamente pelo Nginx, comece com **Somente DNS**.
2. Emita um certificado com o nome `*.crm.exemplo.com` via DNS-01. O wildcard cobre um nível TLS. Inclua também `crm.exemplo.com` como nome separado se o próprio domínio base for usado.
3. Configure o servidor para aceitar `*.crm.exemplo.com` e encaminhar o hostname original, caminho e query string ao Perfex. No CloudPanel, use o editor de Vhost do site que atende os subdomínios. O certificado precisa estar instalado nesse vhost.
4. Em **Multiempresa → Configurações globais → Endereços personalizados**, marque **Usar wildcard ou domínios já apontados**, preencha `crm.exemplo.com` e escolha **Endereço individual por empresa**. Salve as preferências.
5. Para organizações existentes, confirme **Organizações → Aplicar DNS**. A revisão mostra os nomes que serão testados. Novas empresas recebem seu endereço no provisionamento. O cron nativo continua testando os pendentes.

Se quiser que a Cloudflare administre o registro, escolha a opção correspondente e habilite **Usar um wildcard compartilhado para novos endereços**. Um wildcard existente com tipo, destino e proxy compatíveis será reutilizado e continuará sob propriedade de quem o criou.

O mesmo procedimento funciona em outro servidor web que encaminhe os hosts ao Perfex. Use um domínio base por organização ou defina um domínio próprio para uma empresa em **Organizações → Consultar / editar**. É necessário que o DNS e o HTTPS desses domínios também estejam configurados. O domínio base próprio de uma organização sempre gera endereços individuais. Um domínio próprio de empresa substitui o endereço gerado no modo individual.

## Configuração do servidor

Use um vhost separado para os subdomínios, com o mesmo diretório do Perfex e o mesmo destino PHP-FPM do site principal. Deixe o vhost atual da central como está. Esta é uma referência de Nginx para adaptar aos valores do site. O bloco PHP-FPM do seu CloudPanel pode usar uma porta TCP no lugar do socket.

```nginx
server {
    listen 443 ssl;
    server_name *.crm.exemplo.com;
    root /caminho/do/perfex;

    ssl_certificate     /etc/letsencrypt/live/crm-exemplo/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/crm-exemplo/privkey.pem;

    location / {
        rewrite ^ /index.php last;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param HTTPS on;
        fastcgi_pass unix:/caminho/do/php-fpm.sock;
    }
}
```

O `fastcgi_params` deve manter `REQUEST_URI` com `$request_uri` e o Host original. O vhost acima faz o Multiempresa validar todos os pedidos, inclusive de arquivos. Evite copiar regras estáticas do site principal que sirvam `/uploads/`, PHP ou arquivos privados diretamente sob um subdomínio. No proxy reverso, preserve o Host original. Se o proxy termina HTTPS, configure no módulo somente o IP do proxy confiável para interpretar `X-Forwarded-Proto`.

Caso use Cloudflare com proxy, confirme que o certificado da borda cobre o nome completo. O Universal SSL de uma zona `exemplo.com` cobre `empresa.exemplo.com`. Para `empresa.crm.exemplo.com`, use cobertura adicional na borda ou deixe o registro em **Somente DNS** para o servidor apresentar o Let's Encrypt.

## Emissão e renovação no servidor

Com Certbot e o plugin DNS do seu provedor instalados, o DNS-01 permite emitir e renovar o mesmo wildcard automaticamente. Para Cloudflare, use um token dedicado à zona com permissão DNS Edit, guardado em um arquivo acessível apenas ao usuário que roda o Certbot. Exemplo com o plugin `certbot-dns-cloudflare`:

```sh
certbot certonly --dns-cloudflare \
  --dns-cloudflare-credentials /etc/letsencrypt/cloudflare.ini \
  --cert-name crm-exemplo \
  -d '*.crm.exemplo.com' \
  --deploy-hook 'nginx -t && systemctl reload nginx'
```

Instale o certificado inicial no vhost e habilite o agendamento de renovação do Certbot da distribuição. O hook recarrega o Nginx depois das renovações. Em outro provedor, use o plugin DNS correspondente. A opção Cloudflare for SaaS do módulo continua disponível para solicitar HTTPS por hostname pela API, quando a conta permite, inclusive com Let's Encrypt como autoridade. Um certificado wildcard no servidor dispensa essa opção para os endereços cobertos.

## Acompanhar a liberação

Em **Organizações → Consultar / editar → Verificação dos endereços**, veja se cada host aguarda resolução pública, conexão HTTPS, certificado da Cloudflare ou confirmação da instalação. O módulo usa a origem comprovada para habilitar o endereço. Um endereço que ainda está pendente não redireciona a empresa para um site indisponível. Endereços desconhecidos não entram em nenhuma empresa. Ao trocar um endereço, a aprovação do substituto vem antes da desativação da rota anterior de mesmo escopo.

- [Vhosts no CloudPanel](https://www.cloudpanel.io/docs/v2/frontend-area/vhost/)
- [Certificados no CloudPanel](https://www.cloudpanel.io/docs/v2/frontend-area/tls/)
- [Validação DNS-01 da Let's Encrypt](https://letsencrypt.org/docs/challenge-types/#dns-01-challenge)
- [Plugin Cloudflare do Certbot](https://certbot-dns-cloudflare.readthedocs.io/en/stable/)
- [Cobertura TLS para subdomínios Cloudflare](https://developers.cloudflare.com/fundamentals/manage-domains/manage-subdomains/#ssltls-for-subdomains)
