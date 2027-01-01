# Fonts

The theme uses **Inter** (body) and **Space Grotesk** (headings), self-hosted so no visitor data goes to Google.

You don't need to add anything: the deploy workflow runs `scripts/vendor.sh`, which downloads both from npm (Fontsource) and saves them here as `inter-latin.woff2` and `space-grotesk-latin.woff2`.

If they're ever missing, the site falls back to the system font, so nothing breaks.
