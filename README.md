# Dropline

Domains, web hosting, WordPress hosting, professional email and SSL for people and small businesses across the USA. Customers search and check out through our GoDaddy reseller storefront (plid 602914).

## What's here

- `index.html`: the whole site (layout, styles and scripts in one file)
- `articles.json`: the guides shown in the Learn section
- `favicon.ico`, `dropline-icon.svg`, `apple-touch-icon.png`: site icons
- `robots.txt`, `sitemap.xml`, `google22e9dd377447a408.html`: search engine files
- `.cpanel.yml`: copies the site files to dropline.us when cPanel deploys this repo

## How buying works

The site uses the GoDaddy reseller Storefront API (`https://www.secureserver.net/api/v1/`):

- live domain search: `domains/602914/?q=<name>`
- product catalog: `catalog/602914/products`
- add to cart: a form POST to `cart/602914/?redirect=true`, which redirects to checkout

Store settings (reseller ID, store links, phone and email) are in the `CONFIG` block at the top of the script in `index.html`.

## Adding a guide

Add an entry to `articles.json` with `id`, `title`, `excerpt`, `cat`, `date`, `mins`, `img`, `img_alt`, `credit` and `body` (blocks of type `p`, `h`, `tip`, `ul`, `ol` and `cta`). Product links inside text use `[label](#hosting)`, with targets `#top`, `#transfer`, `#hosting`, `#wordpress` and `#shop`.
