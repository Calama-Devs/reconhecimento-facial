# Testes no celular

As telas de rosto (cadastro e "Quem sou eu?") usam a câmera do navegador. O navegador só libera a
câmera em endereço seguro: `https://` ou `http://localhost` na própria máquina. Por isso, no celular,
`http://reconhecimento-facial.test` ou `http://192.168.x.x` não abrem a câmera.

Há três caminhos, do mais simples ao que exige mais preparo.

## 1. Direto em produção

`https://rf.ifrocalama.com` já tem HTTPS. Para testar o que já foi publicado, basta entrar pelo
celular com uma conta que tenha as permissões `faces.cadastrar` (cadastro de rosto) e
`laboratorio.usar` ("Quem sou eu?").

Cuidado: tudo o que se faz ali é real. As fotos cadastradas ficam guardadas e cada tentativa entra na
auditoria. Use só o próprio rosto ou o de quem concordou, e exclua as fotos de teste depois
(**Pessoas → número de fotos → Excluir**).

## 2. Subdomínio de homologação no servidor

Um segundo site no CloudPanel (por exemplo `homologa-rf.ifrocalama.com`), com banco, `.env`, chaves
e serviço facial próprios, publicado a partir de outro ramo. Serve para testar no celular antes de
publicar, sem misturar com os dados de produção.

O que é preciso:

1. No CloudPanel: site PHP 8.5, usuário do site, banco e certificado (Let's Encrypt ou Cloudflare).
2. No Cloudflare: o registro DNS do subdomínio.
3. Um `.env` próprio, com chaves diferentes das de produção (`encryption.key`, `auditoria.chave`,
   `FOTOS_CHAVE`, `servicofacial.chave`).
4. O serviço facial noutra porta (por exemplo 8766), porque a 8765 é a de produção: muda
   `servicofacial.endereco` no `.env` e a porta em `servico-facial/sistema/iniciar.sh`, e a unidade
   do systemd ganha outro nome.
5. Um job de deploy para o ramo de homologação, igual ao de produção, com outra pasta e outro usuário.

Decidido em 18/12/2026: a homologação separada só entra quando o sistema começar a ser usado no
campus. Até lá, use o caminho 1 ou o 3.

## 3. Túnel HTTPS temporário para a máquina com Laragon

Um túnel dá um endereço `https://` público que leva até o servidor local. Bom para testar no celular
o que ainda não foi publicado.

Com o `cloudflared` (gratuito, sem conta para túneis rápidos):

1. Instale o `cloudflared` pelo site oficial da Cloudflare.
2. No `.env` local, aponte `app.baseURL` para o endereço que o túnel vai mostrar (passo 4) e
   mantenha o serviço facial rodando (`uvicorn principal:app --host 127.0.0.1 --port 8765`).
3. Suba o servidor local na porta 8089:

   ```bash
   php -S localhost:8089 -t public vendor/codeigniter4/framework/system/rewrite.php
   ```

4. Em outro terminal:

   ```bash
   cloudflared tunnel --url http://localhost:8089
   ```

   Ele mostra um endereço como `https://palavras-aleatorias.trycloudflare.com`. Ponha esse endereço
   no `app.baseURL` e abra-o no celular.

5. Ao terminar, feche o túnel (Ctrl+C) e volte o `app.baseURL` para `http://reconhecimento-facial.test/`.

Cuidados:

- Enquanto o túnel está aberto, qualquer pessoa com o endereço chega à tela de login. Use só contas
  de teste com senha forte e feche o túnel logo depois.
- O servidor embutido do PHP atende uma requisição por vez: as telas ficam mais lentas que em
  produção. Os tempos medidos assim não valem para a meta de desempenho.
- Não use fotos de pessoas reais no banco local; ele não tem as proteções do servidor.

## O que conferir no celular

- A câmera frontal abre e a imagem aparece espelhada, como num espelho.
- O oval fica verde só com o rosto centralizado, de frente e perto o bastante.
- No cadastro, as 3 fotos saem sozinhas e as miniaturas aparecem nítidas.
- No "Quem sou eu?", a decisão aparece em menos de 1 s depois do enquadramento.
- Girar o celular e voltar não trava a câmera.
- Ao sair da página, a luz da câmera apaga.
