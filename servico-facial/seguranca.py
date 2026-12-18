"""Conferência da chave do serviço em todas as rotas."""

from __future__ import annotations

import hmac

from fastapi import Header, HTTPException, Request, status


def exigir_chave(
    request: Request,
    x_chave_servico: str | None = Header(default=None),
) -> None:
    """Recusa a requisição sem o cabeçalho X-Chave-Servico correto (comparação em tempo constante)."""
    esperada: str = request.app.state.configuracao.chave
    recebida = x_chave_servico or ""

    if not hmac.compare_digest(recebida.encode(), esperada.encode()):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Chave do serviço ausente ou incorreta.",
        )
