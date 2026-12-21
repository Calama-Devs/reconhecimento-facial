-- =====================================================================================================
-- Calibragem do limiar e da margem do reconhecimento facial
-- =====================================================================================================
--
-- Só lê: não altera nenhuma tabela. As duas tabelas temporárias somem quando a conexão fecha.
--
-- Como coletar: siga o roteiro de docs/calibragem-com-voluntarios.md. Em resumo:
--   1. Cada voluntário faz uma rodada de 24 tentativas na página "Quem sou eu?", variando luz,
--      distância, ângulo e acessórios. Anote o horário de início e de fim e a conta do operador.
--   2. Faça também rodadas com pessoas que NÃO têm rosto cadastrado (pessoa_real_id NULL).
--   3. Uma pessoa por vez na frente da câmera: a rodada é o que diz quem estava ali.
--   4. Deixe o limiar e a margem da tela no padrão; a simulação (consulta 5) testa os outros valores.
--
-- Como rodar: preencha a tabela rodadas abaixo e execute o arquivo inteiro numa conexão só.
--   Em produção, da máquina de quem desenvolve: bash docs/sql/rodar-em-producao.sh docs/sql/calibragem.sql
--   As consultas 3 e 4 só mostram linhas com duas ou mais pessoas cadastradas ou rodadas de quem não tem
--   cadastro: com uma pessoa só, não há com quem confundir.
--
-- Tentativas sem rosto ficam de fora. Tentativas gravadas antes de 19/12/2026 que não foram aceitas
-- não têm a pessoa mais parecida e ficam de fora das consultas 2 a 5.
-- =====================================================================================================

SET time_zone = '-04:00';

DROP TEMPORARY TABLE IF EXISTS rodadas;
CREATE TEMPORARY TABLE rodadas (
    rotulo         VARCHAR(60) NOT NULL,  -- sem nome de pessoa: "Voluntário 1", "Não cadastrado 2"...
    pessoa_real_id INT UNSIGNED NULL,     -- id da pessoa em frente à câmera; NULL se não tem cadastro
    conta          VARCHAR(30) NULL,      -- conta do operador (canto superior direito); NULL: qualquer uma
    inicio         DATETIME(3) NOT NULL,
    fim            DATETIME(3) NOT NULL
);

-- Preencha aqui, uma linha por rodada (horário de Porto Velho).
-- Exemplo: ('Voluntário 2, webcam', 12, 'operador.um', '2026-12-22 09:18', '2026-12-22 09:24')
INSERT INTO rodadas (rotulo, pessoa_real_id, conta, inicio, fim) VALUES
    ('Voluntário 1', 1, 'teste', '2026-12-19 08:00:00', '2026-12-19 23:59:59');

DROP TEMPORARY TABLE IF EXISTS tentativas;
CREATE TEMPORARY TABLE tentativas AS
SELECT
    r.rotulo,
    r.pessoa_real_id,
    i.id,
    i.pessoa_sugerida_id,
    i.similaridade,
    i.similaridade_segunda,
    i.limiar,
    i.margem,
    i.decisao,
    i.tempos,
    -- Maior semelhança com alguém que não é a pessoa da frente (o "impostor" mais forte).
    CASE
        WHEN r.pessoa_real_id IS NULL OR i.pessoa_sugerida_id <> r.pessoa_real_id THEN i.similaridade
        ELSE i.similaridade_segunda
    END AS semelhanca_errada
FROM identificacoes i
JOIN rodadas r ON i.ocorrido_em BETWEEN r.inicio AND r.fim
LEFT JOIN users u ON u.id = i.usuario_id
WHERE i.origem = 'laboratorio'
  AND (r.conta IS NULL OR u.username = r.conta)
  AND i.decisao <> 'sem_rosto';

-- -----------------------------------------------------------------------------------------------------
-- 1. Resumo por rodada: o que a tela decidiu com o limiar e a margem usados na hora
-- -----------------------------------------------------------------------------------------------------
SELECT
    rotulo                                                                    AS rodada,
    IF(MAX(pessoa_real_id) IS NULL, 'não', 'sim')                             AS cadastrada,
    COUNT(*)                                                                  AS tentativas,
    SUM(decisao = 'reconhecido' AND pessoa_sugerida_id = pessoa_real_id)      AS acertos,
    SUM(decisao = 'reconhecido' AND NOT (pessoa_sugerida_id <=> pessoa_real_id)) AS aceitacoes_indevidas,
    SUM(decisao = 'ambiguo')                                                  AS ambiguas,
    SUM(decisao = 'desconhecido')                                             AS nao_reconhecidas,
    MIN(limiar)                                                               AS limiar_min,
    MAX(limiar)                                                               AS limiar_max
FROM tentativas
GROUP BY rotulo
ORDER BY rotulo;

-- -----------------------------------------------------------------------------------------------------
-- 2. Semelhança de quem está cadastrado com o próprio cadastro
--    O limiar precisa ficar abaixo do p5 para não recusar quem é da casa.
--    "confusoes" conta as tentativas em que outra pessoa ficou em primeiro lugar.
-- -----------------------------------------------------------------------------------------------------
WITH agrupadas AS (
    SELECT IF(c.copia = 1, t.rotulo, '(todas)') AS rodada, t.pessoa_sugerida_id = t.pessoa_real_id AS certa,
        t.similaridade
    FROM tentativas t
    CROSS JOIN (SELECT 1 AS copia UNION ALL SELECT 2) c
    WHERE t.pessoa_real_id IS NOT NULL
      AND t.pessoa_sugerida_id IS NOT NULL
),
ordenadas AS (
    SELECT rodada, certa, similaridade,
        ROW_NUMBER() OVER (PARTITION BY rodada, certa ORDER BY similaridade) AS n,
        COUNT(*) OVER (PARTITION BY rodada, certa)                           AS total
    FROM agrupadas
)
SELECT
    rodada,
    SUM(certa)                                             AS tentativas,
    SUM(NOT certa)                                         AS confusoes,
    MIN(IF(certa, similaridade, NULL))                     AS menor,
    MIN(IF(certa AND n >= CEIL(0.05 * total), similaridade, NULL)) AS p5,
    MIN(IF(certa AND n >= CEIL(0.10 * total), similaridade, NULL)) AS p10,
    MIN(IF(certa AND n >= CEIL(0.50 * total), similaridade, NULL)) AS mediana,
    MAX(IF(certa, similaridade, NULL))                     AS maior
FROM ordenadas
GROUP BY rodada
ORDER BY rodada = '(todas)', rodada;

-- -----------------------------------------------------------------------------------------------------
-- 3. Maior semelhança com uma pessoa errada, por rodada
--    O limiar precisa ficar acima do maior valor, com folga. Inclui as rodadas de quem não é
--    cadastrado (a primeira colocada) e as de quem é (a segunda colocada, ou a primeira se errada).
-- -----------------------------------------------------------------------------------------------------
WITH agrupadas AS (
    SELECT IF(c.copia = 1, t.rotulo, '(todas)') AS rodada, t.semelhanca_errada
    FROM tentativas t
    CROSS JOIN (SELECT 1 AS copia UNION ALL SELECT 2) c
    WHERE t.semelhanca_errada IS NOT NULL
      AND (t.pessoa_sugerida_id IS NOT NULL OR t.pessoa_real_id IS NULL)
),
ordenadas AS (
    SELECT rodada, semelhanca_errada,
        ROW_NUMBER() OVER (PARTITION BY rodada ORDER BY semelhanca_errada) AS n,
        COUNT(*) OVER (PARTITION BY rodada)                                AS total
    FROM agrupadas
)
SELECT
    rodada,
    COUNT(*)                                                       AS tentativas,
    MIN(IF(n >= CEIL(0.50 * total), semelhanca_errada, NULL))      AS mediana,
    MIN(IF(n >= CEIL(0.95 * total), semelhanca_errada, NULL))      AS p95,
    MIN(IF(n >= CEIL(0.99 * total), semelhanca_errada, NULL))      AS p99,
    MAX(semelhanca_errada)                                         AS maior
FROM ordenadas
GROUP BY rodada
ORDER BY rodada = '(todas)', rodada;

-- -----------------------------------------------------------------------------------------------------
-- 4. Margem: diferença entre a própria pessoa (1ª) e a segunda colocada
--    A margem precisa ficar abaixo do p5 para não marcar como "parecido com mais de uma pessoa"
--    quem é da casa. Só aparece com duas ou mais pessoas no índice.
-- -----------------------------------------------------------------------------------------------------
WITH agrupadas AS (
    SELECT IF(c.copia = 1, t.rotulo, '(todas)') AS rodada, t.similaridade - t.similaridade_segunda AS diferenca
    FROM tentativas t
    CROSS JOIN (SELECT 1 AS copia UNION ALL SELECT 2) c
    WHERE t.pessoa_sugerida_id = t.pessoa_real_id
      AND t.similaridade_segunda IS NOT NULL
),
ordenadas AS (
    SELECT rodada, diferenca,
        ROW_NUMBER() OVER (PARTITION BY rodada ORDER BY diferenca) AS n,
        COUNT(*) OVER (PARTITION BY rodada)                        AS total
    FROM agrupadas
)
SELECT
    rodada,
    COUNT(*)                                               AS tentativas,
    MIN(diferenca)                                         AS menor,
    MIN(IF(n >= CEIL(0.05 * total), diferenca, NULL))      AS p5,
    MIN(IF(n >= CEIL(0.50 * total), diferenca, NULL))      AS mediana
FROM ordenadas
GROUP BY rodada
ORDER BY rodada = '(todas)', rodada;

-- -----------------------------------------------------------------------------------------------------
-- 5. Simulação: o que teria acontecido com cada limiar (de 0,30 a 0,70) e a margem abaixo
--    recusas_indevidas: quem é cadastrado e não foi aceito como ele mesmo (incômodo, fila).
--    aceitacoes_indevidas: alguém aceito como outra pessoa (grave: precisa ser zero).
--    Escolha o menor limiar com aceitacoes_indevidas = 0 e alguma folga acima dele.
-- -----------------------------------------------------------------------------------------------------
SET @margem_simulada = 0.05;

WITH RECURSIVE limiares (limiar) AS (
    SELECT CAST(0.30 AS DECIMAL(5, 4))
    UNION ALL
    SELECT CAST(limiar + 0.01 AS DECIMAL(5, 4)) FROM limiares WHERE limiar < 0.70
),
julgadas AS (
    SELECT
        l.limiar,
        t.pessoa_real_id IS NOT NULL AS cadastrada,
        t.similaridade >= l.limiar
            AND ROUND(t.similaridade - COALESCE(t.similaridade_segunda, -1), 4) >= @margem_simulada AS aceita,
        t.pessoa_sugerida_id <=> t.pessoa_real_id AS pessoa_certa
    FROM limiares l
    CROSS JOIN tentativas t
    WHERE t.similaridade IS NOT NULL
      AND t.pessoa_sugerida_id IS NOT NULL
)
SELECT
    limiar,
    SUM(cadastrada)                                                       AS tentativas_cadastradas,
    SUM(cadastrada AND NOT (aceita AND pessoa_certa))                     AS recusas_indevidas,
    ROUND(100 * SUM(cadastrada AND NOT (aceita AND pessoa_certa)) / NULLIF(SUM(cadastrada), 0), 1)
                                                                          AS recusas_pct,
    SUM(aceita AND NOT pessoa_certa)                                      AS aceitacoes_indevidas,
    ROUND(100 * SUM(aceita AND NOT pessoa_certa) / COUNT(*), 2)           AS aceitacoes_pct
FROM julgadas
GROUP BY limiar
ORDER BY limiar;

-- -----------------------------------------------------------------------------------------------------
-- 6. Tempos (ms) das tentativas
--    servidor: PHP com a chamada ao serviço (meta: até 300 ms no p95).
--    servico: só o serviço facial. navegador: captura e compressão da foto no aparelho.
-- -----------------------------------------------------------------------------------------------------
WITH medidas AS (
    SELECT e.etapa, CAST(JSON_UNQUOTE(JSON_EXTRACT(t.tempos, e.caminho)) AS DECIMAL(10, 2)) AS ms
    FROM tentativas t
    CROSS JOIN (
        SELECT 1 AS ordem, 'servidor' AS etapa, '$.php' AS caminho
        UNION ALL SELECT 2, 'servico', '$.total'
        UNION ALL SELECT 3, 'navegador', '$.navegador'
    ) e
),
ordenadas AS (
    SELECT etapa, ms,
        ROW_NUMBER() OVER (PARTITION BY etapa ORDER BY ms) AS n,
        COUNT(*) OVER (PARTITION BY etapa)                 AS total
    FROM medidas
    WHERE ms IS NOT NULL
)
SELECT
    etapa,
    COUNT(*)                                         AS tentativas,
    MIN(IF(n >= CEIL(0.50 * total), ms, NULL))       AS p50,
    MIN(IF(n >= CEIL(0.95 * total), ms, NULL))       AS p95,
    MAX(ms)                                          AS maior
FROM ordenadas
GROUP BY etapa
ORDER BY FIELD(etapa, 'servidor', 'servico', 'navegador');
