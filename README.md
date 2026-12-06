# Dropline

Domains, web hosting, WordPress hosting, professional email and SSL for people and small businesses across the USA. Customers search and check out through our GoDaddy reseller storefront (plid 602914).

## What's here

- `index.html`: the whole site (layout, styles and scripts in one file)
- `articles.json`: the guides shown in the Learn section
- `favicon.ico`, `dropline-icon.svg`, `apple-touch-icon.png`: site icons
- `robots.txt`, `sitemap.xml`, `google22e9dd377447a408.html`: search engine files
- `.cpanel.yml`: copies the site files to dropline.us when cPanel deploys this repo
- `account/`: the free website builder for members (sign up, log in, editor, live preview, publish)
- `admin/`: the owner dashboard (members, websites, suspend, reset passwords)
- `s/`: serves published member websites at `dropline.us/s/name`
- `app/`: shared PHP code (blocked from visitors by `app/.htaccess`)

## How buying works

The site uses the GoDaddy reseller Storefront API (`https://www.secureserver.net/api/v1/`):

- live domain search: `domains/602914/?q=<name>`
- product catalog: `catalog/602914/products`
- add to cart: a form POST to `cart/602914/?redirect=true`, which redirects to checkout

Store settings (reseller ID, store links, phone and email) are in the `CONFIG` block at the top of the script in `index.html`.

## Adding a guide

Add an entry to `articles.json` with `id`, `title`, `excerpt`, `cat`, `date`, `mins`, `img`, `img_alt`, `credit` and `body` (blocks of type `p`, `h`, `tip`, `ul`, `ol` and `cta`). Product links inside text use `[label](#hosting)`, with targets `#top`, `#transfer`, `#hosting`, `#wordpress` and `#shop`.

## Website builder

Needs PHP 7.4 or newer with PDO SQLite (standard on cPanel hosting). No database setup is required.

- Data (members and websites) is stored in `dropline-data/dropline.sqlite`, created automatically **next to** the website folder (outside public view). Back up that folder.
- Uploaded photos go in `uploads/` inside the website folder.
- **Owner setup:** the first time you open `dropline.us/admin/`, a file `dropline-data/SETUP-CODE.txt` is created. Open it in cPanel File Manager and enter the code to create your owner login.
- Free plan limits and the "Made with Dropline" badge are set at the top of `app/bootstrap.php`.
- **Password resets:** members click "Forgot your password?" on the login page and get a one-time link by email (expires in 60 minutes). Emails are sent from `no-reply@dropline.us` using the server's PHP mail; create that mailbox in cPanel > Email Accounts, then use "Send me a test email" in the owner dashboard (Account page) to check delivery. Failed sends are logged to `dropline-data/mail-errors.log`. Changing a password signs out the person's other devices.
