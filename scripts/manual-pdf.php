<?php
/**
 * Convierte un manual de docs/manual/ a PDF con la marca de ElectroHR (estilo de la orden de compra).
 *
 *   php scripts/manual-pdf.php <clave> [salida.pdf]
 *   php scripts/manual-pdf.php human_resources     -> docs/manual/human_resources.pdf
 *
 * Requiere `composer install` y Google Chrome (otra ruta: variable de entorno CHROME).
 */

$root = dirname(__DIR__);
require "$root/vendor/autoload.php";

$key = $argv[1] ?? null;
$source = "$root/docs/manual/$key.md";
if (! $key || ! is_file($source)) {
    fwrite(STDERR, "Uso: php scripts/manual-pdf.php <clave> [salida.pdf]\n");
    foreach (glob("$root/docs/manual/[!_]*.md") as $file) {
        fwrite(STDERR, '  '.basename($file, '.md')."\n");
    }
    exit(1);
}
$output = $argv[2] ?? "$root/docs/manual/$key.pdf";

$md = file_get_contents($source);
preg_match('/\A---\n(.*?)\n---\n/s', $md, $front);
$meta = function (string $field) use ($front, $key) {
    if (! preg_match("/^$field:[ \t]*(.+)$/m", $front[1] ?? '', $m)) {
        fwrite(STDERR, "Falta '$field' en el encabezado de $key.md\n");
        exit(1);
    }

    return trim($m[1]);
};
$name = htmlspecialchars($meta('name'));
$area = htmlspecialchars($meta('area'));
$date = date('d/m/Y', strtotime($meta('generated_at')));

$md = preg_replace('/\A---\n.*?\n---\n/s', '', $md);
$md = preg_replace('/<!--.*?-->\n?/s', '', $md);
$md = preg_replace('/\A\s*# .*\n/', '', $md);
$html = (new League\CommonMark\GithubFlavoredMarkdownConverter())->convert($md)->getContent();

// las imágenes se referencian relativas al .md: se incrustan en el HTML
$html = preg_replace_callback('/<img src="(?!data:|https?:)([^"]+)"/', function ($m) use ($source) {
    $file = dirname($source).'/'.rawurldecode($m[1]);
    if (! is_file($file)) {
        fwrite(STDERR, "No existe la imagen: {$m[1]}\n");
        exit(1);
    }

    return '<img src="data:'.mime_content_type($file).';base64,'.base64_encode(file_get_contents($file)).'"';
}, $html);

$toc = [];
$n = 0;
$html = preg_replace_callback('/<h([23])>(.*?)<\/h\1>/', function ($m) use (&$toc, &$n) {
    $id = 's'.(++$n);
    $toc[] = [(int) $m[1], $id, $m[2]];
    return "<h{$m[1]} id=\"$id\">{$m[2]}</h{$m[1]}>";
}, $html);

// cada tarea (h4 + su texto) se mantiene junta en la misma página
$html = preg_replace('/(<h4>.*?)(?=<h[234][ >]|\z)/s', "<section class=\"task\">$1</section>\n", $html);

$index = '';
foreach ($toc as [$level, $id, $text]) {
    $index .= "<div class=\"toc$level\"><a href=\"#$id\">$text</a></div>";
}

$logo = 'data:image/jpeg;base64,'.base64_encode(file_get_contents("$root/public/assets/images/logo-dark.png"));

$page = <<<HTML
<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title>Manual de $name · ElectroHR</title>
<style>
@page {
  size: letter portrait; margin: 18mm 15mm 18mm;
  @top-left { content: "ELECTRO SERVICIOS HR, S.A. DE C.V."; font: bold 8px Arial; color: #2a2e7a; }
  @top-right { content: "Manual de uso · $name"; font: 8px Arial; color: #555; }
  @bottom-left { content: "Generado el $date"; font: 8px Arial; color: #555; }
  @bottom-right { content: "Página " counter(page) " de " counter(pages); font: 8px Arial; color: #555; }
}
* { -webkit-print-color-adjust: exact; print-color-adjust: exact; box-sizing: border-box; }
body { margin: 0; font: 11px/1.45 Arial, sans-serif; color: #000; }
a { color: inherit; text-decoration: none; }
.head { width: 100%; border-collapse: collapse; }
.head td { border: 1px solid #999; padding: 10px; }
.head img { width: 180px; display: block; margin-bottom: 4px; }
.head small { font-size: 10px; color: #555; }
.title { text-align: right; font-size: 18px; font-weight: bold; color: #2a2e7a; }
.meta { text-align: right; margin-top: 6px; }
.stripe { display: flex; height: 4px; margin: 8px 0 14px; }
.stripe i:nth-child(1) { flex: 5; background: #2a2e7a; }
.stripe i:nth-child(2) { flex: 1; background: #f9cd31; }
.stripe i:nth-child(3) { flex: 3; background: #d6222a; }
.index { columns: 2; column-gap: 24px; }
.toc2 { font-weight: bold; color: #2a2e7a; border-bottom: 1px solid #999; margin: 9px 0 3px; break-after: avoid; }
.toc3 { padding-left: 8px; }
.content { break-before: page; }
h2 { font-size: 15px; color: #fff; background: #2a2e7a; border-left: 6px solid #d6222a; padding: 6px 10px; margin: 18px 0 10px; break-after: avoid; }
h3 { font-size: 13px; color: #2a2e7a; border-bottom: 2px solid #f9cd31; padding-bottom: 3px; margin: 16px 0 8px; break-after: avoid; }
h4 { font-size: 11px; background: #f0f0f0; border: 1px solid #999; padding: 4px 8px; margin: 0; break-after: avoid; }
.task { break-inside: avoid; margin-bottom: 9px; }
.task > h4 ~ * { margin: 0; padding: 6px 8px; border: 1px solid #999; border-top: 0; }
.task > h4 ~ blockquote p { margin: 0; }
.task > h4 ~ ol { padding-left: 26px; }
main img { display: block; max-width: 100%; max-height: 150mm; margin: 0 auto; }
p, ul { margin: 6px 0; }
ul { padding-left: 18px; }
li { margin-bottom: 3px; }
strong { font-weight: bold; }
blockquote { background: #fef6da; border-left: 4px solid #f9cd31 !important; break-inside: avoid; margin: 0; padding: 6px 8px; }
table:not(.head) { width: 100%; border-collapse: collapse; font-size: 10px; margin: 6px 0; }
table:not(.head) th, table:not(.head) td { border: 1px solid #999; padding: 5px 6px; text-align: left; vertical-align: top; }
table:not(.head) th { background: #f0f0f0; color: #2a2e7a; }
tr { break-inside: avoid; }
thead { display: table-header-group; }
</style></head><body>
<table class="head"><tr>
<td width="35%"><img src="$logo" alt="Electro Servicios HR"><small>ELECTRO SERVICIOS HR, S.A. DE C.V.</small></td>
<td><div class="title">Manual de uso: $name</div>
<div class="meta"><strong>Área:</strong> $area<br><strong>Fecha:</strong> $date</div></td>
</tr></table>
<div class="stripe"><i></i><i></i><i></i></div>
<div class="index">$index</div>
<main class="content">$html</main>
</body></html>
HTML;

$tmp = tempnam(sys_get_temp_dir(), 'manual').'.html';
file_put_contents($tmp, $page);
$chrome = getenv('CHROME') ?: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
if (is_file($output)) {
    unlink($output);
}
exec(escapeshellarg($chrome).' --headless=new --disable-gpu --no-pdf-header-footer '
    .escapeshellarg("--print-to-pdf=$output").' '.escapeshellarg($tmp).' 2>&1', $log, $code);
unlink($tmp);
if ($code !== 0 || ! is_file($output)) {
    fwrite(STDERR, "Chrome no generó el PDF:\n".implode("\n", $log)."\n");
    exit(1);
}
echo "PDF generado: $output\n";
