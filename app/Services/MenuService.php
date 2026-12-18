<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Router\Exceptions\RouterException;
use CodeIgniter\Shield\Entities\User;
use Config\Menu;

/**
 * Monta o menu lateral com os itens que a conta pode ver (Config\Menu, formato do Hub).
 */
final class MenuService
{
    private const CAMPOS_OBRIGATORIOS = ['titulo', 'rota', 'padraoAtivo', 'icone'];

    private readonly Menu $configuracao;

    public function __construct(?Menu $configuracao = null)
    {
        $this->configuracao = $configuracao ?? config(Menu::class);
    }

    /**
     * Itens da conta logada; sem login, nenhum.
     *
     * @return list<array{categoria: string|null, titulo: string, url: string, icone: string, ativo: bool}>
     */
    public function itensVisiveis(): array
    {
        $usuario = auth()->user();

        return $usuario === null ? [] : $this->filtrarItensVisiveis($usuario);
    }

    /**
     * @return list<array{categoria: string|null, titulo: string, url: string, icone: string, ativo: bool}>
     */
    public function filtrarItensVisiveis(User $usuario): array
    {
        $visiveis        = [];
        $ultimaCategoria = null;

        foreach ($this->configuracao->itens as $indice => $item) {
            if (! $this->itemValido($item, $indice) || ! $this->podeVer($usuario, $item['permissao'] ?? null)) {
                continue;
            }

            $url = $this->resolverUrl($item['rota']);

            if ($url === null) {
                continue;
            }

            $categoria = trim((string) ($item['categoria'] ?? ''));
            $exibir    = null;

            if ($categoria !== '' && $categoria !== $ultimaCategoria) {
                $exibir          = $categoria;
                $ultimaCategoria = $categoria;
            }

            $visiveis[] = [
                'categoria' => $exibir,
                'titulo'    => $item['titulo'],
                'url'       => $url,
                'icone'     => $item['icone'],
                'ativo'     => url_is($item['padraoAtivo']),
            ];
        }

        return $visiveis;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function itemValido(array $item, int $indice): bool
    {
        foreach (self::CAMPOS_OBRIGATORIOS as $campo) {
            if (! isset($item[$campo]) || ! is_string($item[$campo]) || trim($item[$campo]) === '') {
                log_message('warning', 'Menu: item {indice} ignorado, campo "{campo}" ausente ou vazio.', [
                    'indice' => $indice,
                    'campo'  => $campo,
                ]);

                return false;
            }
        }

        return true;
    }

    private function resolverUrl(string $rota): ?string
    {
        try {
            return url_to($rota);
        } catch (RouterException) {
            log_message('warning', 'Menu: rota "{rota}" não encontrada.', ['rota' => $rota]);

            return null;
        }
    }

    /**
     * @param list<string>|string|null $permissao
     */
    private function podeVer(User $usuario, array|string|null $permissao): bool
    {
        if ($permissao === null || $permissao === '' || $permissao === []) {
            return true;
        }

        foreach ((array) $permissao as $nome) {
            if ($usuario->can($nome)) {
                return true;
            }
        }

        return false;
    }
}
