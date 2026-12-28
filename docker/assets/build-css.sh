#!/bin/sh
# Compile assets/src/scss/base.scss -> public/build/css/base.min.css (sous-ensemble Bootstrap 3 / Gentelella utilisé)
#         assets/src/scss/reef.scss -> public/build/css/reef.min.css (thème récif, chargé après base)
# (Dart Sass + Autoprefixer, remplace l'ancienne chaîne gulp 3 / Ruby Sass)
# Usage : docker compose run --rm assets            (compilation unique)
#         docker compose run --rm assets --watch    (recompile à chaque modification)
set -e
cd /app
OUT=public/build/css
SASS="npx --yes sass@2.3.0"
PREFIX="npx --yes -p postcss-cli@12.0.0 -p autoprefixer@10.7.1 postcss --use autoprefixer --no-map -r"

build() {
    $SASS --no-source-map --style=compressed assets/src/scss/base.scss "$OUT/base.min.css"
    $SASS --no-source-map --style=compressed assets/src/scss/reef.scss "$OUT/reef.min.css"
    $PREFIX "$OUT/base.min.css" "$OUT/reef.min.css"
    echo "$(date '+%H:%M:%S') CSS compilé : $OUT/base.min.css, $OUT/reef.min.css (thème récif)"
}

build
if [ "$1" = "--watch" ]; then
    echo "Surveillance de assets/src/scss (Ctrl+C pour arrêter)…"
    last=""
    while true; do
        sum=$(find assets/src/scss -name '*.scss' -exec md5sum {} + | md5sum)
        if [ -n "$last" ] && [ "$sum" != "$last" ]; then build || true; fi
        last=$sum
        sleep 1
    done
fi
