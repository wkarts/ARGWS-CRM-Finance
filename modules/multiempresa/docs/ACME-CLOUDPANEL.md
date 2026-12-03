# Let’s Encrypt em PHP no CloudPanel

Abra **Multiempresa → Configurações globais → Let’s Encrypt no servidor de origem → Configurar no CloudPanel**. O modal tem o passo a passo e o botão **Baixar publicador TLS**. O recurso inicia desativado e usa o cron existente do Perfex para emitir e renovar via ACME. O publicador recebe o certificado pelo socket local e cuida da instalação e da recarga do Nginx.

Esta integração atende um domínio base wildcard por instalação, por exemplo `*.crm.exemplo.com`. Cobre subdomínios de um nível, como `empresa.crm.exemplo.com`. O domínio base `crm.exemplo.com` e domínios próprios externos continuam usando seus certificados específicos. A validação automatizada publica TXT pela API da Cloudflare, seja no DNS principal ou em uma zona delegada.

## 1. Preparar o DNS

| Registro | Tipo | Exemplo |
| --- | --- | --- |
| `*.crm.exemplo.com` | CNAME | `origem.exemplo.com`, que aponta para o servidor do Perfex |
| `_acme-challenge.crm.exemplo.com` | CNAME opcional | `crm-validacao.dns.exemplo.net`, se a validação for delegada |

O destino do wildcard deve servir o DNS sem proxy quando o certificado apresentado ao navegador for o do Nginx. Se a Cloudflare estiver na frente como proxy, a borda também precisa cobrir os subdomínios. Use um API Token com edição de DNS restrita à zona que receberá o TXT e informe o ID dessa zona no card. Sem delegação, o módulo usa `_acme-challenge.crm.exemplo.com`. Com delegação, usa exatamente o destino informado no card, depois de confirmar o CNAME. Os demais TXT são preservados.

## 2. Instalar o publicador local

Pré-requisitos do publicador em Debian ou Ubuntu com o Nginx do CloudPanel: Python 3, OpenSSL, certificados de autoridades do sistema e systemd. Identifique o usuário do site que executa o PHP do Perfex. Baixe o script do modal e execute como administrador do servidor, substituindo os valores:

```sh
sudo python3 multiempresa-tls-publisher.py --install \
  --domain crm.exemplo.com \
  --site-user usuario_do_site
```

O instalador prepara um serviço e um socket local em `/run/multiempresa-tls.sock`. O socket é acessível ao usuário PHP indicado. O processo de publicação aceita somente o domínio base fixado pelo administrador do servidor. Os arquivos ativos ficam em `/etc/multiempresa-tls/DOMINIO/current/`, sob controle do administrador do servidor. A chave privada fica fora do diretório público.

## 3. Emitir e ativar o wildcard

1. Preencha o card, aceite os termos, habilite a integração e salve inicialmente em **Homologação**. Veja o andamento no botão **Atualizar situação**. O cron executa uma etapa por vez. O certificado de teste nunca é instalado pelo módulo.
2. Após **Emissão validada em homologação**, altere para **Produção** e salve. Aguarde **Certificado instalado no servidor**. Na primeira emissão, o publicador disponibiliza os arquivos para o vhost.
3. Abra o **Vhost Editor** do CloudPanel. Configure um bloco HTTPS para o wildcard, mantendo a central em seu vhost atual. Use o mesmo diretório de instalação e o mesmo PHP-FPM do Perfex. Ajuste este exemplo à configuração real do site:

```nginx
server {
    listen 443 ssl;
    server_name *.crm.exemplo.com;
    root /caminho/real/do/perfex;

    ssl_certificate     /etc/multiempresa-tls/crm.exemplo.com/current/fullchain.pem;
    ssl_certificate_key /etc/multiempresa-tls/crm.exemplo.com/current/privkey.pem;

    location / {
        rewrite ^ /index.php last;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param HTTPS on;
        fastcgi_pass unix:/caminho/real/do/php-fpm.sock;
    }
}
```

Mantenha o hostname original na requisição. Preserve também o caminho original por meio de `REQUEST_URI`. No CloudPanel, o PHP-FPM pode estar configurado por porta TCP, caso em que o destino deve ser copiado do vhost em uso pelo Perfex. Aplique o mesmo bloco a IPv6 se o DNS publicar AAAA. Nesse vhost, direcione os pedidos ao Perfex para que o módulo resolva o hostname antes de servir os recursos. A central continua usando sua configuração de HTTPS existente.

4. Nas configurações de **Endereços personalizados**, use **Usar wildcard ou domínios já apontados**, informe o domínio base e salve. Aplique o DNS da organização para atualizar as empresas existentes. O Multiempresa libera cada endereço após sua verificação automática por HTTPS.

## Renovação e diagnóstico

Mantenha o cron do Perfex ativo. A renovação começa no terço final da validade do certificado, com pequeno intervalo para distribuição das solicitações. O DNS deve continuar acessível. O publicador verifica a cadeia, o wildcard e a chave, instala o par de arquivos e executa `nginx -t` antes de recarregar. Se a recarga falhar, restaura o par anterior. A validade e o erro da última etapa ficam no card.

```sh
sudo systemctl status multiempresa-tls.socket
sudo journalctl -u 'multiempresa-tls@*.service' -n 50
```

Para trocar domínio, zona ou ambiente com uma emissão pendente, desative a integração, aguarde o cron limpar o TXT e então salve a nova configuração. A simulação de DNS pausa as operações do ACME. Antes de remover o módulo, desative a integração e aguarde a limpeza. O certificado e o vhost sob controle do servidor permanecem disponíveis para administração pelo CloudPanel.

- [Editor de vhosts do CloudPanel](https://www.cloudpanel.io/docs/v2/frontend-area/vhost/)
- [Desafios de validação do Let’s Encrypt](https://letsencrypt.org/docs/challenge-types/)
