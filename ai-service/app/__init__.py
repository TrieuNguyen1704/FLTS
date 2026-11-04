"""FLTS AI service package.

Layout:
- ``config``      environment-driven settings shared by every module.
- ``security``    internal service-token dependency.
- ``schemas``     Pydantic request, provider-draft and response models.
- ``services``    infrastructure and shared logic (Gemini, ChromaDB, retrieval, ingestion, grounding, FSRS).
- ``generators``  learning-object generation (evidence, quiz, flashcard, mindmap, slides).
- ``routers``     thin FastAPI endpoints that delegate to services and generators.

Cross-module calls go through the module object (for example ``gemini.embed(...)`` or
``config.EMBEDDING_BATCH_SIZE``) so tests can monkeypatch one attribute and affect every caller.
"""
