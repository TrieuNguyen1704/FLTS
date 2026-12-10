"""FLTS AI service entry point (``uvicorn main:app``).

Builds the FastAPI application and mounts the routers. Domain logic lives in the ``app`` package;
see ``app/__init__.py`` for the module layout.
"""
from __future__ import annotations

from fastapi import FastAPI
from fastapi.responses import JSONResponse

from app.config import LOGGER
from app.routers import documents, fsrs, learning_objects, retrieval, system
from rag_pipeline import PipelineError

APP = FastAPI(title='FLTS AI Service', version='0.2.0')
# Keep the conventional ASGI export expected by the Docker uvicorn command.
app = APP


@APP.exception_handler(PipelineError)
async def pipeline_error_handler(_, exc: PipelineError) -> JSONResponse:
    """Ghi log cảnh báo và trả về JSON lỗi chuẩn hóa khi pipeline RAG phát sinh PipelineError."""
    LOGGER.warning('RAG pipeline error code=%s stage=%s status=%s', exc.code, exc.stage, exc.status_code)
    return JSONResponse(status_code=exc.status_code, content={'detail': {'code': exc.code, 'message': str(exc), 'stage': exc.stage}})


for module in (system, fsrs, documents, retrieval, learning_objects):
    APP.include_router(module.router)
