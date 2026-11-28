#!/bin/sh
# Renders the Grav site to plain HTML in ./dist for GitHub Pages.
#   BASE   path prefix to prepend to root-relative links ("" for a custom
#          domain or the org site, "/site" for ttime-ime.github.io/site)
# Needs: php 8.3+, curl, vendor/ (composer install --no-dev).
set -eu
cd "$(dirname "$0")/.."
BASE=${BASE:-}
PORT=${PORT:-8791}
OUT=dist

[ -f vendor/autoload.php ] || { echo "vendor/ is missing: run composer install --no-dev" >&2; exit 1; }

rm -rf "$OUT" && mkdir -p "$OUT"
# Grav 1.x-era deprecations on newer PHP are noise in a build log.
php -d error_reporting="E_ALL & ~E_DEPRECATED" -S "127.0.0.1:$PORT" system/router.php >/dev/null 2>&1 &
PID=$!
trap 'kill $PID 2>/dev/null || true' EXIT
i=0; until curl -fs -o /dev/null "http://127.0.0.1:$PORT/"; do
  i=$((i+1)); [ $i -lt 30 ] || { echo "server did not start" >&2; exit 1; }; sleep 1
done

fetch() { # route, destination file
  mkdir -p "$(dirname "$OUT/$2")"
  curl -fs "http://127.0.0.1:$PORT$1" -o "$OUT/$2"
}
fetch /      index.html
fetch /linux linux/index.html
# 404 page: the home page's shell (header, footer) around a short message.
python3 - "$OUT" <<'PY'
import re, sys
out = sys.argv[1]
home = open(out + "/index.html").read()
head, rest = home.split("<main>", 1)
foot = rest.split("</main>", 1)[1]
body = '<main><section class="hero"><h1>Page not found</h1><p class="lede"><a href="/">Back to the front page</a></p></section></main>'
page = head.replace("<title>" + re.search(r"<title>(.*?)</title>", head).group(1), "<title>Page not found · T-Time") + body + foot
open(out + "/404.html", "w").write(page)
PY

# The release lookup must have worked, or we would publish an empty download section.
grep -q 'class="release-line"' "$OUT/index.html" || { echo "no release data in the page; not publishing" >&2; exit 1; }

mkdir -p "$OUT/user/themes/ttime"
cp -R user/themes/ttime/css user/themes/ttime/js user/themes/ttime/images "$OUT/user/themes/ttime/"

# Root-relative links -> BASE-relative.
if [ -n "$BASE" ]; then
  find "$OUT" -name '*.html' -exec sed -i.bak -E "s#(href|src)=\"/([^/])#\\1=\"$BASE/\\2#g" {} +
  find "$OUT" -name '*.bak' -delete
fi

touch "$OUT/.nojekyll"
[ -f CNAME ] && cp CNAME "$OUT/CNAME"
printf 'User-agent: *\nAllow: /\n' > "$OUT/robots.txt"
echo "built $OUT (BASE='$BASE')"
