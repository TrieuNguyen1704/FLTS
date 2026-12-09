FROM python:3.12-slim
WORKDIR /app
# ChromaDB usage telemetry: off (and its posthog call fails with newer posthog anyway).
ENV ANONYMIZED_TELEMETRY=False
RUN apt-get update && apt-get install -y --no-install-recommends antiword \
    && rm -rf /var/lib/apt/lists/*
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY . .
EXPOSE 8001
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8001"]
