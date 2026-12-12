<?php
// Pronostics Miss France 2027 - stockage partagé (fichier data.json à côté)
// Le code organisateur est lu dans code_officiel.txt (à créer sur le serveur, jamais dans GitHub)
define('CODE_OFFICIEL', trim(@file_get_contents(__DIR__ . '/code_officiel.txt') ?: ''));
const NB = 31;                  // nombre de candidates
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$file = __DIR__ . '/data.json';
$fp = fopen($file, 'c+');
if (!$fp) { http_response_code(500); echo '{"err":"Impossible d\'écrire data.json"}'; exit; }
flock($fp, LOCK_EX);
$raw = stream_get_contents($fp);
$db = json_decode($raw ?: '', true);
if (!is_array($db)) $db = ['players' => [], 'off' => ['t15'=>[], 't5'=>[], 'rank'=>[]]];

function clean_list($a, $max) {
  if (!is_array($a)) return [];
  $out = [];
  foreach ($a as $v) { $v = intval($v); if ($v >= 0 && $v < NB && !in_array($v, $out, true)) $out[] = $v; if (count($out) >= $max) break; }
  return $out;
}
function clean_picks($p) {
  $t15 = clean_list($p['t15'] ?? [], 15);
  $t5 = array_values(array_filter(clean_list($p['t5'] ?? [], 5), fn($i) => in_array($i, $t15, true)));
  $rank = array_values(array_filter(clean_list($p['rank'] ?? [], 5), fn($i) => in_array($i, $t5, true)));
  return ['t15'=>$t15, 't5'=>$t5, 'rank'=>$rank];
}
function save($fp, $db) { ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($db, JSON_UNESCAPED_UNICODE)); fflush($fp); }

$in = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
$a = $_GET['a'] ?? ($in['a'] ?? 'state');

if ($a === 'save') {
  $name = trim(mb_substr(strval($in['name'] ?? ''), 0, 20));
  if ($name === '') { echo '{"err":"Prénom vide"}'; exit; }
  if (!isset($db['players'][$name]) && count($db['players']) >= 60) { echo '{"err":"Trop de joueurs"}'; exit; }
  $db['players'][$name] = clean_picks($in['picks'] ?? []) + ['ts' => time()];
  save($fp, $db);
} elseif ($a === 'off' || $a === 'del' || $a === 'check') {
  if (CODE_OFFICIEL === '' || strval($in['code'] ?? '') !== CODE_OFFICIEL) { echo '{"err":"Mauvais code"}'; exit; }
  if ($a === 'off') { $db['off'] = clean_picks($in['picks'] ?? []); save($fp, $db); }
  if ($a === 'del') { unset($db['players'][strval($in['name'] ?? '')]); save($fp, $db); }
}
flock($fp, LOCK_UN); fclose($fp);
echo json_encode(['ok' => true, 'players' => (object)$db['players'], 'off' => $db['off']], JSON_UNESCAPED_UNICODE);
