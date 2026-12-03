# star-search-mini-hackathon26

A small storefront search service backed by OpenSearch, with a generated product catalog.

## Endpoints

| Endpoint | Purpose |
|---|---|
| `POST /storefront/search` | Product search with filters, sorting and paging |
| `POST /storefront/facets` | Facet values and counts for the same request shape |
| `GET /health` | Service and index status |

Request body for both storefront endpoints:

```json
{
  "term": "blue cotton shirt",
  "filters": {
    "brand": ["Zenmark"],
    "category": ["Apparel"],
    "price": {"min": 10, "max": 80},
    "min_rating": 4,
    "options": {"Color": ["Blue"], "Size": ["M"]},
    "custom_fields": {"Pattern": ["Striped"]}
  },
  "sort": "relevance",
  "page": 1,
  "limit": 20,
  "debug": false
}
```

Every field is optional. `"debug": true` adds the generated OpenSearch queries to the response.

The facets that are returned are configured in `config/facets.json`.

How results are expected to be matched and ordered is specified in [docs/search-requirements.md](docs/search-requirements.md).

## Run

```bash
docker compose up -d --build
docker compose --profile seed run --rm seed
curl -s -X POST localhost:8080/storefront/search -d '{"term":"blue cotton shirt"}'
```

The seed job creates the `products` index from `index/products.json` and loads a generated catalog. It is
deterministic for a given `SEED`. `PRODUCT_COUNT` sets the catalog size (default 200000).

On Linux hosts OpenSearch needs `sysctl -w vm.max_map_count=262144`.

The containers join a Docker network named `star-search-mini` so other tools on the same host can reach
`app` and `opensearch` by name.

## Layout

| Path | Contents |
|---|---|
| `src/Controllers` | Endpoint handlers |
| `src/Queries` | OpenSearch query builders |
| `src/ResponseParsers` | OpenSearch response to API response |
| `src/Search` | OpenSearch client |
| `index/products.json` | Index settings and mapping |
| `scripts/seed_catalog.py` | Catalog generator |

<!-- smoke test: pull request opened by the agent service -->
