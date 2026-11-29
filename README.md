# Dropline

A members' marketplace for buying and selling boats anywhere in the US, from bass lakes to blue water.

## What's here

- `index.html`: the whole site (layout, styles and scripts in one file)
- `photos/`: free photos from [Unsplash](https://unsplash.com), credited on the page
- `articles.json`: the Boat talks articles shown on the static site
- `.nojekyll`: tells GitHub Pages to serve the files as they are

## Deploying with GitHub Pages

1. In this repo, go to **Settings → Pages**.
2. Under **Build and deployment**, set **Source** to **Deploy from a branch**, the branch to **main** and the folder to **/ (root)**, then click **Save**.
3. After a minute or two the site is live at `https://peakfithub.github.io/dropline/`.

GitHub Pages on a private repository needs a paid GitHub plan (Pro, Team or Enterprise). On a free plan, make the repository public first.

## What works on GitHub Pages

- Browse and search, with boat type, make and model dropdowns, location filters and the boat-type photo tiles
- Boat talks articles from `articles.json`
- Sample listings

Member accounts, posting listings, chat, Dock talk and saved boats rely on the live database on claude.ai, so on GitHub Pages the site shows sample data for those. Making them work here needs a backend (for example Supabase or Firebase) for sign-in and storage.

## Adding articles

Add an entry to `articles.json` with these fields: `id`, `title`, `excerpt`, `cat`, `date`, `t` (sort time in ms), `mins`, `img` (optional photo key), `boat`, `color`, and `body` (an array of `p`, `h`, `tip`, `ul` and `ol` blocks).
