# Storefront search requirements

How `POST /storefront/search` is expected to behave when a shopper types a term and sorts by relevance.
Each rule is written so that a reviewer can check it against a result list.

## Terms used

- **Product code**: a product's SKU or the SKU of one of its variants.
- **Product type**: what the product is, for example a shirt, a tent or a desk lamp. A material, colour or
  other describing word in a product's name does not change its type: a wool jacket is a jacket. Types with
  their own name are different types: a T-shirt is not a shirt.
- **Qualifier**: any other word in the query that narrows the request: a colour, a material, a brand,
  an audience such as kids or women, or a feature or use such as waterproof or travel.
- **Full match**: a product of the type asked for that reflects every qualifier in the query.
- **Top results**: the first ten results.

A qualifier is reflected by a product when it is true of that product: the colour is one the product is
available in, the material is what it is made of, the brand is its brand, the audience is one of its
categories, the feature or use is stated in its name, attributes or description.

## Rules

1. **Product code.** When the query is a complete product code, the results are the product with that
   code and nothing else. A shopper who types an exact code is looking for one product; products that only
   resemble the code or are similar in meaning are not returned. Matching ignores letter case.

2. **Partial product code.** When the query is the beginning of a product code, the results are the
   products whose code starts with the text typed, and no others.

3. **Full product name.** When the query is the full name of a product, products with exactly that name
   come first, ahead of products whose name only contains the same words among others.

4. **Product type.** The top results are products of the type the query asks for. A product of another
   type that only mentions the words of the query is not a match. When the query names a type exactly,
   products of that type come before products of a more specific or related type.

5. **Every qualifier.** Each of the top results reflects every qualifier in the query. A product that
   reflects only some of them appears below every full match, and never in the top results while ten or
   more full matches exist.

6. **Name before description.** A product whose name, brand or categories carry the words of the query
   ranks above a product for which a word is found only in its description or attributes.

7. **All words before some words.** A product that matches every word of the query ranks above a product
   that matches only some of the words.

8. **Single word queries.** For a query that is one word naming a product type, a material or a use, the
   top results are products for which that word is their type, their material or a stated use, in that
   order of preference.

9. **Wording.** Letter case, word order and singular or plural forms do not change which products match.

10. **Order among equally good matches.** Products that satisfy the rules above equally well are ordered
    by units sold, highest first, then by product id, lowest first. The same request always returns the
    same order.

11. **Visibility.** Only visible products are returned.

## Priority

When rules pull in different directions, the lower number wins: an exact product code or name match
outranks everything else, then product type, then qualifiers, then where the words were found.
