# Retirada de Emitentes no Finance 4.0.6

A gestão de empresas passa pelo Multiempresa. O Finance retira o código executável de Emitentes 1.0.2, seu menu, a configuração obrigatória e a ativação durante o provisionamento. As migrations 101 e 102 ficam arquivadas aqui com o conteúdo original, fora do diretório de módulos.

A atualização preserva as tabelas cadastrais, vínculos, auditoria e referências históricas usadas no financeiro. A migration 144 do Multiempresa elimina apenas registros de disponibilidade e a seleção padrão do recurso retirado. Depois da atualização, o administrador da principal pode ativar Multiempresa em Recursos e disponibilizar NFS-e Nacional e Asaas para cada empresa. O SMTP compartilhado fica em Empresas → Configurações globais.

Para reversão operacional, restaure a imagem anterior junto da cópia correspondente do banco de dados e do estado privado do Multiempresa.
