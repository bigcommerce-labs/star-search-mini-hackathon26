FROM python:3.12-slim

ENV PIP_NO_CACHE_DIR=1 \
    PIP_DISABLE_PIP_VERSION_CHECK=1 \
    PYTHONUNBUFFERED=1 \
    MODEL_DIR=/models

WORKDIR /srv

COPY requirements.txt ./
RUN pip install -r requirements.txt

COPY server.py ./
RUN python -c "import server; server.load_model()"

ENV HF_HUB_OFFLINE=1

EXPOSE 8000

CMD ["python", "server.py"]
