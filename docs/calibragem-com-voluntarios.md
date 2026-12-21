# Rodada de calibragem com voluntários

O limiar padrão (0,50, margem 0,05) saiu do LFW: fotos de jornal, quase todas de adultos, com outro
perfil de pessoas. A rodada com voluntários mede o que o LFW não mede:

- **Quem é da casa é reconhecido** com as câmeras e a luz do campus? (recusas indevidas)
- **Pessoas parecidas entre si** (parentes, irmãos) se confundem? (aceitações indevidas)
- **Quem não tem cadastro** é recusado? (aceitações indevidas)
- **Tempos** no servidor e no aparelho.

Ela não prova taxas pequenas: com 150 tentativas de quem não tem cadastro e nenhuma aceita, o erro
real ainda pode chegar a 2% (regra dos três: 3 ÷ tentativas). Taxas abaixo de 1% vêm do LFW
(`servico-facial/calibrar_lfw.py`); os voluntários confirmam o comportamento nas condições reais.

## 1. Quem participa

| Grupo | Quantos | Observação |
|---|---|---|
| Cadastrados | 10 a 15 | Variar idade, sexo, tom de pele, óculos e barba. Incluir parentes ou pessoas parecidas, se houver. |
| Não cadastrados | 5 a 10 | De preferência, parecidos com algum cadastrado (irmão, primo). |

Meta: pelo menos 300 tentativas de cadastrados e 150 de não cadastrados.

**Só maiores de idade nesta rodada.** O termo de ciência oficial ainda depende do encarregado de
dados do IFRO; alunos menores entram só depois dele, com autorização do responsável.

## 2. Preparo

1. **Termo de participação.** Cada voluntário lê e assina o termo provisório (seção 7).
2. **Cadastro dos voluntários cadastrados**, como será no campus: **Pessoas → Nova pessoa**, depois
   **Rosto** (3 fotos). Anote o número da pessoa: é o que aparece no endereço da tela de rosto
   (`/pessoas/12/rosto` → 12).
3. **Conta do operador.** Quem segura o aparelho entra com a própria conta; o nome dela aparece no
   canto superior direito. Duas rodadas ao mesmo tempo só em contas diferentes.
4. **Limiar e margem da tela no padrão.** Não altere os campos do laboratório: a consulta simula os
   outros valores depois.
5. **Aparelho.** Defina o aparelho de cada rodada (celular ou computador com webcam). Para comparar,
   repita a rodada do mesmo voluntário noutro aparelho, como rodada separada.

## 3. Roteiro de cada voluntário (24 tentativas, uns 5 minutos)

Na página **Quem sou eu?**, uma pessoa por vez na frente da câmera. Anote o horário de início antes
da primeira tentativa e o de fim depois da última.

| Bloco | Condição | Tentativas |
|---|---|---|
| A | De frente, boa luz, distância normal | 4 |
| B | Mais longe (braço esticado ou 1 m) | 3 |
| C | Bem perto | 3 |
| D | Rosto um pouco virado: esquerda, direita, cima, baixo | 4 |
| E | Contraluz (janela ou lâmpada atrás) | 3 |
| F | Pouca luz ou luz de lado | 3 |
| G | Acessório: óculos (pôr ou tirar), boné ou máscara no queixo | 2 |
| H | Expressão: sorrindo, falando | 2 |

Não cadastrados fazem o mesmo roteiro.

Se aparecer **"Reconhecido"** com outra pessoa, anote na observação: é o caso mais importante da
rodada.

## 4. Ficha de anotação

Sem nomes: o rótulo identifica a rodada, e o número da pessoa liga ao cadastro.

| Rótulo | Pessoa (nº ou "não cadastrado") | Conta do operador | Aparelho | Início | Fim | Observações |
|---|---|---|---|---|---|---|
| Voluntário 1 | 12 | | celular | 09:10 | 09:16 | |
| Voluntário 1, webcam | 12 | | webcam | 09:18 | 09:24 | |
| Não cadastrado 1 | não cadastrado | | celular | 09:30 | 09:36 | |

## 5. Resultado

1. Passe a ficha para a tabela `rodadas` em `docs/sql/calibragem.sql` (uma linha por rodada; `NULL`
   em `pessoa_real_id` para não cadastrado).
2. Rode em produção, da máquina de quem desenvolve:

   ```bash
   bash docs/sql/rodar-em-producao.sh docs/sql/calibragem.sql
   ```

3. Leia nesta ordem:
   - **Consulta 1:** acertos e aceitações indevidas por rodada, com o limiar da hora.
   - **Consulta 2:** semelhança de quem é da casa. O limiar precisa ficar abaixo do p5.
   - **Consulta 3:** maior semelhança com pessoa errada. O limiar precisa ficar acima do maior, com
     folga.
   - **Consulta 5:** simulação. Escolha o menor limiar com `aceitacoes_indevidas = 0` e
     `recusas_pct` aceitável (até uns 5%).
   - **Consulta 6:** tempos (meta: servidor até 300 ms no p95).
4. Não desça abaixo de 0,45 mesmo que a rodada permita: com 1.664 pessoas do LFW, 0,45 já aceitava
   3% de quem não tem cadastro. O índice do campus vai ter esse tamanho.
5. Se as recusas passarem de 5% com 0,50, veja na consulta 1 e nas observações quais blocos falham:
   costuma ser luz (E, F) ou distância (B), e a correção é orientar a pessoa ou ajustar a captura,
   não baixar o limiar.

## 6. Depois da rodada

- **Não cadastrados:** nada a apagar. A imagem da tentativa nunca é guardada; ficam só o resultado e
  as medidas.
- **Cadastrados que não vão usar o sistema:** excluir a pessoa (**Pessoas → Editar → Excluir pessoa**), o
  que apaga fotos e vetores e fica na auditoria.
- **A ficha de papel:** guardar com os termos até o fim da calibragem e depois descartar.

## 7. Termo de participação (provisório)

> Participo voluntariamente do teste do sistema de reconhecimento facial do IFRO Campus Porto Velho
> Calama. O teste serve só para ajustar o sistema que vai liberar o acesso ao campus.
>
> Se eu for cadastrado: o sistema guarda 3 fotos do meu rosto, criptografadas, e um vetor numérico
> calculado a partir delas. Ao fim da calibragem, elas são excluídas, a menos que eu peça para
> continuar cadastrado.
>
> Nas tentativas de reconhecimento, a imagem não é guardada: ficam só o resultado e as medidas.
>
> Posso desistir a qualquer momento e pedir a exclusão dos meus dados.
>
> Nome: ______________________ Assinatura: ______________________ Data: ___/___/______
