import os
import time

from fastembed import TextEmbedding

import seed_catalog

MODEL = os.environ.get("EMBEDDING_MODEL", "BAAI/bge-small-en-v1.5")
MODEL_DIR = os.environ.get("MODEL_DIR", "/models")
OUTPUT = os.environ.get("EMBEDDINGS_PATH", "data/product-embeddings.bin")
BATCH = int(os.environ.get("EMBED_BATCH", "64"))
WORKERS = int(os.environ.get("EMBED_WORKERS", "0")) or None


def main():
    count = seed_catalog.COUNT
    model = TextEmbedding(MODEL, cache_dir=MODEL_DIR)
    texts = (seed_catalog.embedding_text(document) for document in seed_catalog.catalog())

    os.makedirs(os.path.dirname(OUTPUT) or ".", exist_ok=True)
    partial = OUTPUT + ".partial"
    started = time.time()
    written = 0
    with open(partial, "wb") as handle:
        handle.write(seed_catalog.EMBEDDING_HEADER.pack(
            seed_catalog.EMBEDDING_MAGIC, count, seed_catalog.EMBEDDING_DIMENSIONS, seed_catalog.SEED
        ))
        for vector in model.embed(texts, batch_size=BATCH, parallel=WORKERS):
            handle.write(vector.astype("<f4").tobytes())
            written += 1
            if written % 10000 == 0:
                rate = written / (time.time() - started)
                print(f"embedded {written}/{count} ({rate:.0f}/s)", flush=True)

    if written != count:
        raise SystemExit(f"embedded {written} products, expected {count}")
    os.replace(partial, OUTPUT)
    print(
        f"done: {written} embeddings of {seed_catalog.EMBEDDING_DIMENSIONS} dimensions, "
        f"{os.path.getsize(OUTPUT) / 1e6:.1f} MB in {time.time() - started:.1f}s -> {OUTPUT}",
        flush=True,
    )


if __name__ == "__main__":
    main()
