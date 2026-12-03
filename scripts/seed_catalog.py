import bisect
import itertools
import json
import os
import random
import struct
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime, timedelta, timezone

OPENSEARCH_URL = os.environ.get("OPENSEARCH_URL", "http://localhost:9200").rstrip("/")
INDEX = os.environ.get("PRODUCT_INDEX", "products")
COUNT = int(os.environ.get("PRODUCT_COUNT", "200000"))
SEED = int(os.environ.get("SEED", "42"))
BATCH = int(os.environ.get("BULK_BATCH", "1000"))
MAX_VARIANTS = int(os.environ.get("MAX_VARIANTS", "24"))
MAPPING_PATH = os.environ.get("MAPPING_PATH", "index/products.json")
REQUEST_LOG_INDEX = os.environ.get("REQUEST_LOG_INDEX", "request-log")
REQUEST_LOG_MAPPING_PATH = os.environ.get("REQUEST_LOG_MAPPING_PATH", "index/request-log.json")
PIPELINE = os.environ.get("SEARCH_PIPELINE", "hybrid-search")
PIPELINE_PATH = os.environ.get("PIPELINE_PATH", "index/hybrid-search-pipeline.json")
EMBEDDINGS_PATH = os.environ.get("EMBEDDINGS_PATH", "data/product-embeddings.bin")
EMBEDDING_DIMENSIONS = 384
EMBEDDING_HEADER = struct.Struct("<4sIII")
EMBEDDING_MAGIC = b"PEV1"
REFERENCE_DATE = datetime(2026, 12, 1, tzinfo=timezone.utc)

COLORS = [
    "Black", "White", "Blue", "Red", "Green", "Grey", "Navy", "Brown",
    "Beige", "Pink", "Yellow", "Purple", "Orange", "Teal", "Olive", "Gold",
]
BASIC_SIZES = ["Small", "Medium", "Large"]

DEPARTMENTS = {
    "Apparel": {
        "types": ["Shirt", "T-Shirt", "Hoodie", "Jacket", "Jeans", "Shorts", "Dress", "Skirt", "Sweater", "Socks"],
        "materials": ["Cotton", "Linen", "Wool", "Polyester", "Denim", "Silk", "Fleece"],
        "adjectives": ["Classic", "Relaxed", "Slim", "Vintage", "Everyday", "Breathable", "Heritage", "Soft"],
        "price": (38, 0.5),
        "options": {
            "Color": COLORS,
            "Size": ["XS", "S", "M", "L", "XL", "XXL"],
            "Fit": ["Slim", "Regular", "Relaxed"],
        },
        "custom_fields": {
            "Fabric Weight": ["Light", "Medium", "Heavy", "Extra Heavy"],
            "Neckline": ["Crew", "V-Neck", "Collared", "Hooded", "Scoop", "Mock", "Henley", "Boat"],
            "Sleeve Length": ["Sleeveless", "Short", "Three Quarter", "Long", "Extra Long"],
            "Pattern": ["Solid", "Striped", "Plaid", "Floral", "Polka Dot", "Camo", "Checked", "Graphic",
                        "Herringbone", "Paisley", "Tie Dye", "Colour Block"],
            "Care": ["Machine Wash", "Hand Wash", "Dry Clean", "Cold Wash", "Line Dry", "Tumble Dry"],
            "Season": ["Spring", "Summer", "Autumn", "Winter"],
            "Occasion": ["Casual", "Work", "Formal", "Sport", "Lounge", "Party", "Travel", "Outdoor"],
        },
    },
    "Footwear": {
        "types": ["Sneakers", "Boots", "Sandals", "Loafers", "Running Shoes", "Slippers"],
        "materials": ["Leather", "Canvas", "Suede", "Mesh", "Rubber"],
        "adjectives": ["Classic", "Lightweight", "Rugged", "Waterproof", "Everyday", "Performance", "Cushioned"],
        "price": (72, 0.45),
        "options": {
            "Color": COLORS[:10],
            "Size": ["6", "7", "8", "9", "10", "11", "12", "13"],
            "Width": ["Narrow", "Regular", "Wide"],
        },
        "custom_fields": {
            "Closure": ["Lace Up", "Slip On", "Velcro", "Buckle", "Zip"],
            "Sole Material": ["Rubber", "EVA", "Leather", "Cork", "Foam", "Gum"],
            "Heel Height": ["Flat", "Low", "Mid", "High", "Platform"],
            "Arch Support": ["Neutral", "Moderate", "High"],
        },
    },
    "Home": {
        "types": ["Lamp", "Rug", "Pillow", "Blanket", "Curtain", "Vase", "Mug", "Towel", "Mirror"],
        "materials": ["Cotton", "Ceramic", "Glass", "Wool", "Bamboo", "Linen", "Metal"],
        "adjectives": ["Modern", "Minimal", "Vintage", "Handmade", "Cozy", "Signature", "Textured"],
        "price": (34, 0.6),
        "options": {"Color": COLORS, "Size": BASIC_SIZES},
        "custom_fields": {
            "Room": ["Living Room", "Bedroom", "Kitchen", "Bathroom", "Office", "Hallway", "Patio", "Nursery"],
            "Style": ["Scandinavian", "Industrial", "Bohemian", "Farmhouse", "Mid Century", "Coastal",
                      "Traditional", "Rustic", "Art Deco", "Japandi"],
            "Shape": ["Round", "Square", "Rectangular", "Oval", "Hexagonal", "Irregular"],
            "Assembly Required": ["Yes", "No"],
        },
    },
    "Kitchen": {
        "types": ["Knife Set", "Frying Pan", "Blender", "Kettle", "Cutting Board", "Water Bottle", "Lunch Box"],
        "materials": ["Stainless Steel", "Bamboo", "Glass", "Cast Iron", "Silicone", "Plastic"],
        "adjectives": ["Professional", "Compact", "Heavy Duty", "Non Stick", "Everyday", "Insulated"],
        "price": (45, 0.6),
        "options": {"Color": COLORS[:8], "Capacity": ["0.5L", "1L", "1.5L", "2L", "3L"]},
        "custom_fields": {
            "Dishwasher Safe": ["Yes", "No"],
            "Heat Source": ["Gas", "Induction", "Electric", "Oven", "Open Fire"],
            "BPA Free": ["Yes", "No"],
            "Piece Count": ["1", "2", "3", "4", "5", "6", "8", "10", "12", "16"],
        },
    },
    "Electronics": {
        "types": ["Headphones", "Speaker", "Charger", "Keyboard", "Mouse", "Monitor Stand", "Phone Case", "Smart Watch"],
        "materials": ["Aluminum", "Plastic", "Silicone", "Glass", "Leather"],
        "adjectives": ["Wireless", "Compact", "Portable", "Premium", "Foldable", "Slim", "Fast"],
        "price": (68, 0.8),
        "options": {"Color": COLORS[:6], "Storage": ["64GB", "128GB", "256GB", "512GB", "1TB"]},
        "custom_fields": {
            "Battery Life": ["4 hours", "6 hours", "8 hours", "10 hours", "12 hours", "18 hours", "24 hours",
                             "36 hours", "48 hours", "72 hours"],
            "Connectivity": ["Bluetooth", "USB-C", "USB-A", "Wi-Fi", "Lightning", "Wired"],
            "Compatibility": ["iOS", "Android", "Windows", "macOS", "Linux", "ChromeOS", "PlayStation", "Xbox",
                              "Switch", "Smart TV", "Universal", "Tablet"],
            "Voltage": ["5V", "12V", "110V", "240V"],
            "Noise Cancelling": ["Yes", "No"],
        },
    },
    "Outdoors": {
        "types": ["Tent", "Backpack", "Sleeping Bag", "Hiking Poles", "Camp Stove", "Cooler", "Hammock"],
        "materials": ["Nylon", "Polyester", "Aluminum", "Canvas", "Carbon Fiber"],
        "adjectives": ["Rugged", "Lightweight", "Waterproof", "Compact", "Expedition", "Ultralight"],
        "price": (95, 0.6),
        "options": {"Color": COLORS[:8], "Size": BASIC_SIZES},
        "custom_fields": {
            "Season Rating": ["2 Season", "3 Season", "4 Season", "Summer Only"],
            "Capacity": ["1 Person", "2 Person", "3 Person", "4 Person", "6 Person", "20L", "30L", "45L", "60L", "75L"],
            "Waterproof Rating": ["None", "1000mm", "2000mm", "3000mm", "5000mm", "10000mm"],
            "Packed Weight": ["0.5kg", "1kg", "1.5kg", "2kg", "2.5kg", "3kg", "4kg", "5kg", "6kg", "8kg",
                              "10kg", "12kg", "15kg", "18kg", "20kg"],
        },
    },
    "Sports": {
        "types": ["Yoga Mat", "Dumbbell Set", "Jump Rope", "Bike Helmet", "Tennis Racket", "Soccer Ball", "Gym Bag"],
        "materials": ["Rubber", "Foam", "Nylon", "Carbon Fiber", "Polyester", "Cast Iron"],
        "adjectives": ["Performance", "Pro", "Training", "Lightweight", "Heavy Duty", "Non Slip"],
        "price": (42, 0.6),
        "options": {"Color": COLORS[:10], "Weight": ["2kg", "5kg", "8kg", "10kg", "15kg", "20kg"]},
        "custom_fields": {
            "Skill Level": ["Beginner", "Intermediate", "Advanced", "Professional"],
            "Sport": ["Yoga", "Running", "Cycling", "Tennis", "Soccer", "Basketball", "Swimming", "Boxing",
                      "Climbing", "Golf", "Pilates", "CrossFit", "Rowing", "Skating", "Hiking"],
            "Indoor Outdoor": ["Indoor", "Outdoor", "Both"],
        },
    },
    "Beauty": {
        "types": ["Shampoo", "Moisturizer", "Lip Balm", "Perfume", "Sunscreen", "Face Mask"],
        "materials": ["Organic", "Vegan", "Mineral", "Botanical"],
        "adjectives": ["Hydrating", "Gentle", "Daily", "Nourishing", "Lightweight", "Signature"],
        "price": (22, 0.55),
        "options": {
            "Scent": ["Unscented", "Lavender", "Citrus", "Vanilla", "Rose", "Coconut", "Mint", "Sandalwood",
                      "Jasmine", "Ocean"],
            "Volume": ["50ml", "100ml", "200ml", "500ml"],
        },
        "custom_fields": {
            "Skin Type": ["Normal", "Dry", "Oily", "Combination", "Sensitive", "All"],
            "SPF": ["None", "15", "30", "50", "70", "100"],
            "Cruelty Free": ["Yes", "No"],
            "Fragrance Family": ["Floral", "Woody", "Fresh", "Oriental", "Fruity", "Herbal", "Gourmand", "Aquatic"],
        },
    },
    "Toys": {
        "types": ["Puzzle", "Board Game", "Building Blocks", "Plush Toy", "Toy Car", "Kite"],
        "materials": ["Wood", "Plastic", "Cotton", "Cardboard", "Foam"],
        "adjectives": ["Classic", "Giant", "Mini", "Deluxe", "Colourful", "Family"],
        "price": (26, 0.5),
        "options": {"Color": COLORS[:8], "Age Group": ["0-2", "3-5", "6-8", "9-12", "13+"]},
        "custom_fields": {
            "Age Range": ["0-2", "3-5", "6-8", "9-12", "13+", "Adult", "All Ages"],
            "Player Count": ["1", "2", "2-4", "3-6", "4-8", "8+"],
            "Battery Required": ["Yes", "No"],
            "Educational": ["Yes", "No"],
        },
    },
    "Office": {
        "types": ["Notebook", "Pen Set", "Desk Organizer", "Office Chair", "Desk Lamp", "Planner", "Laptop Sleeve"],
        "materials": ["Paper", "Leather", "Metal", "Wood", "Mesh", "Felt"],
        "adjectives": ["Minimal", "Executive", "Compact", "Ergonomic", "Premium", "Everyday"],
        "price": (30, 0.7),
        "options": {"Color": COLORS[:8], "Size": BASIC_SIZES},
        "custom_fields": {
            "Paper Size": ["A4", "A5", "A6", "Letter", "Legal", "B5"],
            "Ruling": ["Lined", "Dotted", "Grid", "Blank", "Planner"],
            "Ink Color": ["Black", "Blue", "Red", "Green", "Purple", "Multi"],
            "Ergonomic": ["Yes", "No"],
        },
    },
}

DEPARTMENT_WEIGHTS = [26, 12, 12, 9, 13, 7, 7, 6, 4, 4]

GLOBAL_CUSTOM_FIELDS = {
    "Country of Origin": ["Portugal", "Vietnam", "Italy", "Mexico", "India", "Turkey", "Japan", "Canada",
                          "Germany", "Brazil", "Poland", "Thailand", "Spain", "Peru", "Morocco", "Kenya",
                          "Sweden", "Indonesia", "France", "Chile", "Romania", "Egypt", "Nepal", "Ireland",
                          "Australia"],
    "Warranty": ["None", "90 Days", "1 Year", "2 Years", "5 Years", "Lifetime"],
    "Eco Certified": ["Yes", "No"],
    "Gift Wrap": ["Yes", "No"],
    "Release Year": [str(year) for year in range(2015, 2027)],
    "Collection": [f"{season} {year}" for year in range(2022, 2027)
                   for season in ("Spring", "Summer", "Autumn", "Winter", "Holiday", "Core", "Studio", "Limited")],
    "Supplier Code": [f"SUP-{n:04d}" for n in range(1, 2001)],
    "Model Number": [f"MN-{n:05d}" for n in range(1, 20001)],
}
GLOBAL_FIELD_PROBABILITY = 0.8
DEPARTMENT_FIELD_PROBABILITY = 0.85

FEATURES = [
    "durable stitching", "a reinforced base", "quick dry fabric", "an adjustable fit",
    "a matte finish", "recycled materials", "an ergonomic shape", "easy care instructions",
    "a lifetime warranty", "hand finished details", "a water resistant coating", "extra padding",
    "a compact folding design", "a non slip grip", "fast charging support", "a machine washable cover",
    "stain resistant fibres", "a tailored cut", "reflective trim", "a hidden pocket",
]

USES = [
    "daily use", "travel", "the office", "weekend trips", "gifting", "small spaces",
    "outdoor adventures", "home workouts", "cold weather", "summer days", "busy mornings", "long commutes",
]

AUDIENCES = ["Men", "Women", "Kids", "Unisex"]

BRAND_PREFIXES = [
    "Nor", "Vel", "Kai", "Lum", "Tre", "Bex", "Oro", "Zen", "Hal", "Mir",
    "Pax", "Quil", "Rive", "Sol", "Tarn", "Ulo", "Wex", "Yar", "Dov", "Fen",
]
BRAND_SUFFIXES = ["vale", "dane", "ora", "ix", "wyn", "mark", "ton", "lo"]


def http(method, path, body=None, content_type="application/json"):
    data = None
    if body is not None:
        data = body if isinstance(body, bytes) else json.dumps(body).encode()
    request = urllib.request.Request(OPENSEARCH_URL + path, data=data, method=method)
    request.add_header("Content-Type", content_type)
    try:
        with urllib.request.urlopen(request, timeout=300) as response:
            return response.status, json.loads(response.read() or b"{}")
    except urllib.error.HTTPError as error:
        return error.code, json.loads(error.read() or b"{}")


class Weighted:
    def __init__(self, items, weights):
        self.items = items
        self.cumulative = list(itertools.accumulate(weights))
        self.total = self.cumulative[-1]

    def pick(self, rng):
        return self.items[bisect.bisect(self.cumulative, rng.random() * self.total)]


def zipf(items, exponent=1.0):
    return Weighted(items, [1.0 / ((rank + 1) ** exponent) for rank in range(len(items))])


def build_brands(rng):
    brands = [prefix + suffix for prefix in BRAND_PREFIXES for suffix in BRAND_SUFFIXES]
    rng.shuffle(brands)
    return brands[:120]


def ordered_sample(rng, values, count):
    indexes = sorted(rng.sample(range(len(values)), count))
    return [(index, values[index]) for index in indexes]


def build_variants(rng, spec, sku, price):
    option_names = list(spec["options"])
    chosen = [name for name in option_names if rng.random() < (0.9 if name == option_names[0] else 0.6)]
    if not chosen:
        return [], {}

    selections = {}
    for name in chosen:
        values = spec["options"][name]
        selections[name] = ordered_sample(rng, values, rng.randint(1, min(6, len(values))))

    combinations = list(itertools.product(*[selections[name] for name in chosen]))
    if len(combinations) > MAX_VARIANTS:
        combinations = sorted(rng.sample(combinations, MAX_VARIANTS))

    variants = []
    for position, combination in enumerate(combinations, start=1):
        variants.append({
            "sku": f"{sku}-{position:02d}",
            "price": round(price * (1 + 0.04 * sum(index for index, _ in combination[1:])), 2),
            "option_values": [
                {"name": name, "value": value, "sort": index}
                for name, (index, value) in zip(chosen, combination)
            ],
        })

    return variants, {name: [value for _, value in picked] for name, picked in selections.items()}


def build_custom_fields(rng, spec, material, pickers):
    fields = [{"name": "Material", "value": material}]
    for name in GLOBAL_CUSTOM_FIELDS:
        if rng.random() < GLOBAL_FIELD_PROBABILITY:
            fields.append({"name": name, "value": pickers["global_field"][name].pick(rng)})
    for name, values in spec["custom_fields"].items():
        if rng.random() < DEPARTMENT_FIELD_PROBABILITY:
            fields.append({"name": name, "value": rng.choice(values)})
    return fields


def product(product_id, rng, pickers):
    department = pickers["department"].pick(rng)
    spec = DEPARTMENTS[department]
    product_type = pickers["type"][department].pick(rng)
    brand = pickers["brand"].pick(rng)
    material = rng.choice(spec["materials"])
    adjective = rng.choice(spec["adjectives"])
    audience = rng.choice(AUDIENCES) if department in ("Apparel", "Footwear") else None

    base_price, spread = spec["price"]
    price = round(max(2.0, rng.lognormvariate(0, spread) * base_price), 2)
    sku = "{}-{}-{:06d}".format(
        brand[:3].upper(),
        "".join(word[0] for word in product_type.split()).upper() + product_type.replace(" ", "")[1:3].upper(),
        product_id,
    )

    variants, selections = build_variants(rng, spec, sku, price)
    colors = selections.get("Color", [])

    name_parts = [brand, adjective]
    if rng.random() < 0.6:
        name_parts.append(material)
    name_parts.append(product_type)
    if len(colors) == 1 and rng.random() < 0.7:
        name_parts.append("in " + colors[0])
    name = " ".join(name_parts)

    features = rng.sample(FEATURES, 3)
    uses = rng.sample(USES, 2)
    colour_text = f" Available in {', '.join(color.lower() for color in colors)}." if colors else ""
    description = (
        f"The {adjective.lower()} {product_type.lower()} from {brand} is made with {material.lower()}."
        f"{colour_text} It features {features[0]}, {features[1]} and {features[2]}. "
        f"A good choice for {uses[0]} and {uses[1]}."
    )

    categories = [department, product_type]
    if audience:
        categories.append(audience)
    if rng.random() < 0.12:
        categories.append("Sale")
    if rng.random() < 0.08:
        categories.append("New Arrivals")

    keywords = [product_type.lower(), material.lower(), department.lower()] + [color.lower() for color in colors]
    if audience:
        keywords.append(audience.lower())

    review_count = int(rng.paretovariate(1.2)) - 1
    rating = 0.0 if review_count == 0 else round(min(5.0, max(1.0, rng.gauss(4.1, 0.7))) * 2) / 2
    created_at = REFERENCE_DATE - timedelta(seconds=rng.randrange(3 * 365 * 24 * 3600))

    return {
        "product_id": product_id,
        "name": name,
        "sku": sku,
        "description": description,
        "keywords": " ".join(keywords),
        "brand": brand,
        "categories": categories,
        "price": price,
        "is_visible": rng.random() < 0.97,
        "rating": rating,
        "total_sold": min(int(rng.paretovariate(0.9) * 3), 500000),
        "created_at": created_at.strftime("%Y-%m-%dT%H:%M:%SZ"),
        "variants": variants,
        "custom_fields": build_custom_fields(rng, spec, material, pickers),
    }


def catalog(count=COUNT, seed=SEED):
    rng = random.Random(seed)
    brands = build_brands(rng)
    pickers = {
        "department": Weighted(list(DEPARTMENTS), DEPARTMENT_WEIGHTS),
        "type": {name: zipf(spec["types"], 0.6) for name, spec in DEPARTMENTS.items()},
        "brand": zipf(brands, 0.9),
        "global_field": {name: zipf(values, 0.5) for name, values in GLOBAL_CUSTOM_FIELDS.items()},
    }
    for product_id in range(1, count + 1):
        yield product(product_id, rng, pickers)


def embedding_text(document):
    return ". ".join([
        document["name"],
        document["brand"],
        ", ".join(document["categories"]),
        document["keywords"],
        document["description"],
    ])


def open_embeddings(path, count, seed):
    if not path or not os.path.isfile(path):
        return None
    handle = open(path, "rb")
    magic, stored, dimensions, stored_seed = EMBEDDING_HEADER.unpack(handle.read(EMBEDDING_HEADER.size))
    if magic != EMBEDDING_MAGIC or dimensions != EMBEDDING_DIMENSIONS:
        sys.exit(f"{path} is not a {EMBEDDING_DIMENSIONS} dimension product embedding file")
    if stored < count or stored_seed != seed:
        sys.exit(f"{path} holds {stored} products for seed {stored_seed}, need {count} for seed {seed}")
    return handle


def read_embedding(handle):
    vector = struct.unpack(f"<{EMBEDDING_DIMENSIONS}f", handle.read(4 * EMBEDDING_DIMENSIONS))
    return [round(value, 6) for value in vector]


def bulk(lines):
    status, response = http("POST", f"/{INDEX}/_bulk", "\n".join(lines).encode() + b"\n", "application/x-ndjson")
    if status >= 300 or response.get("errors"):
        failed = [item for item in response.get("items", []) if item.get("index", {}).get("error")]
        sys.exit(f"bulk failed ({status}): {json.dumps(failed[:1] or response)[:600]}")


def main():
    with open(MAPPING_PATH) as handle:
        definition = json.load(handle)
    with open(REQUEST_LOG_MAPPING_PATH) as handle:
        http("PUT", f"/{REQUEST_LOG_INDEX}", json.load(handle))
    with open(PIPELINE_PATH) as handle:
        status, response = http("PUT", f"/_search/pipeline/{PIPELINE}", json.load(handle))
    if status >= 300:
        sys.exit(f"search pipeline creation failed ({status}): {json.dumps(response)[:600]}")

    embeddings = open_embeddings(EMBEDDINGS_PATH, COUNT, SEED)
    print(f"product embeddings: {EMBEDDINGS_PATH if embeddings else 'none'}", flush=True)

    http("DELETE", f"/{INDEX}")
    status, response = http("PUT", f"/{INDEX}", definition)
    if status >= 300:
        sys.exit(f"index creation failed ({status}): {json.dumps(response)[:600]}")
    http("PUT", f"/{INDEX}/_settings", {"index": {"refresh_interval": "-1"}})

    started = time.time()
    variants = 0
    custom_fields = 0
    lines = []
    for product_id, document in enumerate(catalog(), start=1):
        if embeddings:
            document["embedding"] = read_embedding(embeddings)
        variants += len(document["variants"])
        custom_fields += len(document["custom_fields"])
        lines.append(json.dumps({"index": {"_id": product_id}}))
        lines.append(json.dumps(document))
        if product_id % BATCH == 0:
            bulk(lines)
            lines = []
            if product_id % (BATCH * 20) == 0:
                print(f"indexed {product_id}/{COUNT}", flush=True)
    if lines:
        bulk(lines)

    http("PUT", f"/{INDEX}/_settings", {"index": {"refresh_interval": "1s"}})
    http("POST", f"/{INDEX}/_refresh")
    http("POST", f"/{INDEX}/_forcemerge?max_num_segments=5")
    _, count = http("GET", f"/{INDEX}/_count")
    print(
        f"done: {count.get('count')} products, {variants} variants, {custom_fields} custom field values "
        f"in {time.time() - started:.1f}s",
        flush=True,
    )


if __name__ == "__main__":
    main()
