<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\IdentificacaoService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark laboratorio:carga [--quantidade 100] [--imagem caminho]
 *
 * Dispara identificações seguidas com uma imagem de teste e informa mediana (p50), p95 e o maior
 * tempo, comparando o p95 do servidor com a meta. Não grava nada no banco.
 */
final class MedirCargaFacial extends BaseCommand
{
    private const IMAGEM_PADRAO = 'servico-facial/testes/imagens/astronauta.png';

    protected $group       = 'Facial';
    protected $name        = 'laboratorio:carga';
    protected $description = 'Mede o tempo das identificações faciais (p50, p95 e maior) com uma imagem de teste.';
    protected $usage       = 'laboratorio:carga [--quantidade 100] [--imagem caminho]';
    protected $options     = [
        '--quantidade' => 'Quantas identificações medir (padrão 100).',
        '--imagem'     => 'Imagem JPEG ou PNG de teste (padrão: a do serviço facial, baixada por baixar_modelos.py).',
    ];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        $quantidade = (string) ($params['quantidade'] ?? CLI::getOption('quantidade') ?? '100');
        $caminho    = (string) ($params['imagem'] ?? CLI::getOption('imagem') ?? ROOTPATH . self::IMAGEM_PADRAO);
        $conteudo   = is_file($caminho) ? file_get_contents($caminho) : false;

        if (! ctype_digit($quantidade)) {
            CLI::error('QUANTIDADE_INVALIDA: informe um número inteiro.');

            return EXIT_USER_INPUT;
        }

        if (! is_string($conteudo) || $conteudo === '') {
            CLI::error('IMAGEM_AUSENTE: não encontrei a imagem de teste em ' . $caminho . '.');

            return EXIT_USER_INPUT;
        }

        CLI::write('Medindo ' . $quantidade . ' identificações...');
        $resultado = service('laboratorio')->medirCarga($conteudo, (int) $quantidade);

        if (! $resultado['sucesso']) {
            CLI::error($resultado['codigo'] . ': ' . $resultado['mensagem']);

            return $resultado['tipo'] === 'validacao' ? EXIT_USER_INPUT : EXIT_ERROR;
        }

        $this->mostrar($resultado);

        return EXIT_SUCCESS;
    }

    /**
     * @param array<string, mixed> $resultado
     */
    private function mostrar(array $resultado): void
    {
        $etapas = [
            'servidor' => 'Servidor (PHP e serviço)',
            'chamada'  => 'Chamada ao serviço',
            'servico'  => 'Serviço facial',
        ];
        $linhas = [];

        foreach ($etapas as $chave => $rotulo) {
            $linhas[] = array_merge([$rotulo], array_map($this->ms(...), array_values($resultado[$chave])));
        }

        CLI::table($linhas, ['Etapa (ms)', 'p50', 'p95', 'Maior', 'Média']);

        $decisoes = [];

        foreach ($resultado['decisoes'] as $decisao => $vezes) {
            $decisoes[] = (IdentificacaoService::DECISOES[$decisao] ?? $decisao) . ': ' . $vezes;
        }

        CLI::write('Decisões: ' . implode('; ', $decisoes) . '.');

        $meta = 'p95 do servidor ' . $this->ms($resultado['servidor']['p95']) . ' ms; meta: até '
            . $this->ms($resultado['meta']) . ' ms.';

        $resultado['dentroDaMeta']
            ? CLI::write('Dentro da meta. ' . $meta, 'green')
            : CLI::write('Acima da meta. ' . $meta, 'yellow');
    }

    private function ms(float $valor): string
    {
        return number_format($valor, 1, ',', '.');
    }
}
