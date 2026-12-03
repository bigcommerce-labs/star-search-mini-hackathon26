import json
import os
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

from fastembed import TextEmbedding

MODEL = os.environ.get("EMBEDDING_MODEL", "BAAI/bge-small-en-v1.5")
MODEL_DIR = os.environ.get("MODEL_DIR", "/models")
PORT = int(os.environ.get("PORT", "8000"))
MAX_TEXTS = int(os.environ.get("MAX_TEXTS", "256"))
THREADS = int(os.environ.get("EMBEDDING_THREADS", "0")) or None


def load_model():
    return TextEmbedding(MODEL, cache_dir=MODEL_DIR, threads=THREADS)


class Handler(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"
    model = None

    def do_GET(self):
        if self.path.rstrip("/") == "/health":
            self.reply(200, {"status": "ok", "model": MODEL})
        else:
            self.reply(404, {"error": "Not found"})

    def do_POST(self):
        if self.path.rstrip("/") != "/embed":
            self.reply(404, {"error": "Not found"})
            return

        try:
            body = json.loads(self.rfile.read(int(self.headers.get("Content-Length", "0"))) or b"{}")
        except ValueError:
            body = None
        texts = body.get("texts") if isinstance(body, dict) else None
        if not isinstance(texts, list) or not texts or not all(isinstance(text, str) for text in texts):
            self.reply(400, {"error": "texts must be a non-empty list of strings"})
            return
        if len(texts) > MAX_TEXTS:
            self.reply(400, {"error": f"at most {MAX_TEXTS} texts per request"})
            return

        vectors = [[round(float(value), 6) for value in vector] for vector in self.model.embed(texts)]
        self.reply(200, {"model": MODEL, "dimensions": len(vectors[0]), "vectors": vectors})

    def reply(self, status, payload):
        data = json.dumps(payload, separators=(",", ":")).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, format, *args):
        pass


def main():
    Handler.model = load_model()
    list(Handler.model.embed(["warm up"]))
    print(f"serving {MODEL} on :{PORT}", flush=True)
    ThreadingHTTPServer(("0.0.0.0", PORT), Handler).serve_forever()


if __name__ == "__main__":
    main()
