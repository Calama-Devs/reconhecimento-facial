# Deploy

Como o Sistema de Acesso chega a produção (`https://rf.ifrocalama.com`).

## Fluxo

Não há etapa manual: todo push na `main` é testado e, se tudo passar, publicado.

1. Commit na `main` e `git push`.
2. O GitHub Actions roda o workflow `.github/workflows/validar-e-publicar.yml`.
3. Os três jobs de validação rodam em paralelo:
   - **Qualidade de código:** PSR-12 (`phpcs`) e PHPStan.
   - **Testes:** PHPUnit com MySQL 8.4.
   - **Segurança e dependências:** procura arquivos sensíveis no repositório (`.env`, dumps, chaves,
     fotos, modelos `.onnx`), valida o `composer.json` e roda `composer audit`.
4. Se os três passarem, o job **Publicar em produção** envia o código ao servidor.

Em pull request para a `main`, só os três jobs de validação rodam; nada é publicado.

Dois deploys nunca rodam ao mesmo tempo: um push novo espera o anterior terminar.

## O que o job de publicação faz

1. Instala as dependências de produção (`composer install --no-dev`) no próprio GitHub.
2. Prepara o acesso SSH com a chave de deploy.
3. **Confere a configuração do servidor:** se o `.env` do servidor não tiver `auditoria.chave` e
   `FOTOS_CHAVE` (64 caracteres hexadecimais cada) e `servicofacial.chave` (32 caracteres ou mais),
   o deploy para aqui, antes de mexer em qualquer arquivo.
4. **Envia os arquivos** com `rsync --delete`, exceto os listados em `.github/deploy/excluir.txt`
   (`.env`, `writable/`, testes, configurações de ferramentas). O que existe só no servidor, como
   o `.env` e as fotos em `writable/`, nunca é apagado nem sobrescrito.
5. **Roda as migrations** (`php spark migrate --all`).
6. **Atualiza o serviço facial** (`servico-facial/sistema/atualizar.sh`): ambiente Python,
   dependências (só quando o `requirements.txt` muda), modelos conferidos pelo SHA-256, unidade do
   systemd, reinício e índice preenchido (`facial:sincronizar`). Se o índice não bater, o deploy falha.
7. **Verifica a cadeia da auditoria** (`php spark auditoria:verificar`). Se a cadeia estiver
   quebrada, o deploy falha e avisa.
8. **Confere se o site responde:** a tela de login devolve 200 e a página inicial, sem sessão,
   redireciona para o login.
9. Apaga a chave SSH do ambiente do GitHub.

Para acompanhar: aba **Actions** do repositório. Uma falha em qualquer passo deixa o job vermelho
e o GitHub avisa por e-mail quem fez o push.

## Segredos do GitHub

Ficam no ambiente `producao` do repositório (Settings → Environments → producao):

| Segredo | Conteúdo |
|---|---|
| `DEPLOY_SERVIDOR` | Endereço do servidor |
| `DEPLOY_CHAVE_SSH` | Chave privada SSH de deploy (ed25519, sem senha), usada só para isto |
| `DEPLOY_KNOWN_HOSTS` | Linha do `known_hosts` do servidor, para conferir a identidade dele |

O usuário SSH, a pasta do site e o comando do PHP ficam no próprio workflow (`DEPLOY_USUARIO`,
`DEPLOY_PASTA`, `DEPLOY_PHP`), porque não são segredos.

## Servidor

- Ubuntu com CloudPanel, PHP 8.5 e MySQL 8.4, atrás do Cloudflare.
- O site roda com um usuário próprio do CloudPanel; a chave pública de deploy fica no
  `~/.ssh/authorized_keys` dele.
- A raiz pública do site no CloudPanel aponta para a pasta `public/` do projeto.
- O PHP-FPM do site roda com o mesmo usuário do site, dono de todo o projeto. Por isso `writable/`
  fica em `750` e as subpastas em `770`, sem permissão para outros usuários. Não use `777`.
- Não há cron por enquanto: as sessões ficam no banco e o próprio CodeIgniter apaga as vencidas.

### `.env` de produção

Criado à mão uma única vez, com permissão `600`. O modelo é o `.env.example`. Em produção:

- `CI_ENVIRONMENT = production`
- `app.baseURL = 'https://rf.ifrocalama.com/'` e `app.forceGlobalSecureRequests = true`
- sem a linha `cookie.secure = false`
- `database.default.*` com o banco e o usuário criados no CloudPanel
- `encryption.key` própria (gerada com `php spark key:generate`)
- `auditoria.chave` própria (64 caracteres hexadecimais)
- `FOTOS_CHAVE` própria (64 caracteres hexadecimais), que cifra as fotos de rosto
- `servicofacial.chave` própria (64 caracteres hexadecimais), que o PHP e o serviço facial usam
- `email.fromEmail`, `email.SMTPHost`, `email.SMTPUser`, `email.SMTPPass`, `email.SMTPPort` e
  `email.SMTPCrypto` da conta que envia os e-mails do sistema

Com o segundo fator ligado, superadmin e administrador só entram com o código enviado por e-mail:
sem o e-mail funcionando, não conseguem entrar. Configure e teste o envio antes de publicar, e mantenha
ao menos um superadmin com acesso à caixa de e-mail cadastrada.

O segundo fator está **desligado temporariamente** desde 19/12/2026, durante os testes de calibragem
(`Config\Auth::$segundoFatorLigado = false`). Religar antes do uso no campus.

As chaves são geradas no próprio servidor, sem aparecer na tela, por exemplo:

```bash
printf '\nFOTOS_CHAVE = %s\n' "$(openssl rand -hex 32)" >> .env
```

Guarde uma cópia de `encryption.key`, `auditoria.chave` e `FOTOS_CHAVE` fora do servidor, num
gerenciador de senhas. Sem a `auditoria.chave`, não dá mais para verificar a auditoria antiga; sem a
`FOTOS_CHAVE`, todas as fotos de rosto ficam ilegíveis. Nenhuma das três pode ser trocada depois que
o sistema estiver em uso. A `servicofacial.chave` pode ser trocada a qualquer momento: basta
reiniciar o serviço facial depois.

### Banco de dados

As migrations criam gatilhos (triggers) que protegem a auditoria. O usuário do banco da aplicação
precisa poder criar gatilhos: com o log binário desligado (padrão do CloudPanel) isso já funciona.
Se o log binário estiver ligado, é preciso `log_bin_trust_function_creators = 1` no MySQL.

### Serviço facial

O serviço em Python (`servico-facial/`) roda como serviço do systemd do usuário do site
(`servico-facial-rf.service`), ouvindo só em `127.0.0.1:8765`. Ele não guarda imagens e começa com o
índice vazio: ao subir, o próprio systemd roda `facial:sincronizar` para preenchê-lo.

- `servico-facial/sistema/iniciar.sh` lê a `servicofacial.chave` do `.env` do sistema e sobe o Uvicorn.
- O ambiente Python (`.venv/`), os modelos (`modelos/`) e a imagem de teste ficam só no servidor;
  o deploy não os envia nem os apaga.
- O "linger" do usuário faz o serviço subir junto com o servidor, sem ninguém logado.

Pré-requisitos, uma vez só, como root:

```bash
apt-get install -y python3.12-venv && loginctl enable-linger ifrocalama-rf
```

## Primeira instalação

1. No CloudPanel, criar o site PHP 8.5, o usuário do site e o banco de dados.
2. Apontar a raiz pública do site para `public/`.
3. Colocar a chave pública de deploy no `authorized_keys` do usuário do site.
4. Cadastrar os três segredos do GitHub.
5. Criar o `.env` de produção (seção anterior).
6. Rodar como root os pré-requisitos do serviço facial (seção anterior).
7. Fazer o primeiro push (ou rodar o workflow de novo na aba Actions).
8. Criar o primeiro superadministrador pelo terminal do servidor:

   ```bash
   php8.5 spark shield:user create -g superadmin
   php8.5 spark shield:user activate -e <e-mail>
   ```

   Depois disso, as demais contas são criadas pela tela **Contas**.

## Desfazer um deploy

Não se mexe nos arquivos do servidor à mão: o próximo deploy apagaria a mudança.

- **Código com problema:** `git revert` do commit na `main` e `git push`. O deploy publica a versão
  anterior.
- **Migration com problema:** escrever uma migration nova que corrija. Rodar `migrate:rollback` em
  produção só com backup do banco e com a certeza de que a reversão não apaga dados.

## Conferências manuais

No servidor, na pasta do site:

```bash
php8.5 spark migrate:status        # migrations aplicadas
php8.5 spark auditoria:verificar   # integridade da cadeia da auditoria
ls writable/logs/                  # logs de erro do dia, se houver
php8.5 spark facial:sincronizar    # índice do serviço facial igual ao banco
php8.5 spark laboratorio:carga     # tempos de identificação (p50, p95, maior)
systemctl --user status servico-facial-rf          # o serviço facial está no ar?
journalctl --user -u servico-facial-rf -n 50       # últimas mensagens do serviço facial
```
