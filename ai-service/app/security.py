"""Internal service-to-service authentication."""
from __future__ import annotations

import os
from typing import Annotated

from fastapi import Header, HTTPException


def require_service_token(authorization: Annotated[str | None, Header()] = None) -> None:
    """Xác thực Bearer token nội bộ từ header Authorization, ném HTTP 401 nếu không hợp lệ."""
    expected = os.getenv('AI_SERVICE_TOKEN', '')
    if not expected or authorization != f'Bearer {expected}':
        raise HTTPException(status_code=401, detail={'code': 'UNAUTHORIZED_SERVICE', 'message': 'A valid internal service token is required.', 'stage': 'authorization'})
