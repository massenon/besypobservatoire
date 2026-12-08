#!/usr/bin/env bash
# CI locale de la phase 0 : style, analyse statique, tests, audits, scan de secrets, build et budgets.
# Usage : bash scripts/ci-local.sh   (PHP 8.3 et Node dans le PATH)
set -euo pipefail
export PAO_DISABLE=1

echo "== Pint";            vendor/bin/pint --test
echo "== Larastan";        vendor/bin/phpstan analyse --no-progress --memory-limit=1G
echo "== Pest";            vendor/bin/pest
echo "== composer audit";  composer audit
echo "== npm audit";       npm audit
echo "== Scan de secrets (motifs usuels, hors vendor/node_modules)"
if grep -rEn --exclude-dir={vendor,node_modules,storage,.git,build} -e '-----BEGIN (RSA |EC )?PRIVATE KEY-----' -e 'AKIA[0-9A-Z]{16}' -e 'sk_live_[0-9a-zA-Z]{10,}' .; then
    echo "Secret potentiel détecté" >&2; exit 1
fi
echo "== Build Vite et budgets (JS initial <= 150 Ko gzip, CSS <= 40 Ko gzip)"
npm run build
php -r '
$m = json_decode(file_get_contents("public/build/manifest.json"), true);
$js = $css = 0;
foreach ($m as $k => $e) {
    if (!empty($e["isEntry"])) { $js += strlen(gzencode(file_get_contents("public/build/".$e["file"]))); }
    foreach (($e["css"] ?? []) as $c) { $css += strlen(gzencode(file_get_contents("public/build/".$c))); }
    if (str_ends_with($k, ".css") && !empty($e["isEntry"])) { $css += strlen(gzencode(file_get_contents("public/build/".$e["file"]))); $js -= strlen(gzencode(file_get_contents("public/build/".$e["file"]))); }
}
printf("JS entrée: %.1f Ko gzip ; CSS: %.1f Ko gzip\n", $js/1024, $css/1024);
exit(($js > 150*1024 || $css > 40*1024) ? 1 : 0);
'
echo "CI locale OK"
