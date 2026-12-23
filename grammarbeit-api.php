<?php
/**
 * Grammarbeit – Server (grammarbeit-api.php)
 *
 * Diese eine Datei auf einen Webspace mit PHP legen, z. B. in den Ordner „www“ bei alwaysdata –
 * gern neben die api.php des Vokabeltesters. Die Dateien stören sich nicht.
 * Die Datei legt ihre Datenbank beim ersten Aufruf selbst an – im Ordner „grammarbeit-daten“
 * neben dem Webordner, also nicht öffentlich abrufbar.
 * Neue Fassung: einfach diese Datei ersetzen. Die Daten bleiben erhalten.
 *
 * Passwort: schützt die Sammlung. Es wird auf der Seite unter „Einrichtung“ festgelegt. Vergessen? Im
 * Ordner „grammarbeit-daten“ die Datei „passwort.php“ löschen – dann lässt sich ein neues festlegen.
 *
 * Durchgänge gehen ohne Passwort. Jeder gehört dem Gerät, auf dem er angelegt wurde: Es hat dafür einen
 * eigenen Schlüssel, der Server kennt nur dessen Prüfsumme. Wer beim Anlegen mit Passwort angemeldet
 * ist, sieht seine Durchgänge auf allen angemeldeten Geräten.
 *
 * Lösungen verlassen den Server nur mit Passwort oder Schlüssel – einzige Ausnahme: In einer Probearbeit
 * bekommen Lernende sie nach ihrer endgültigen Abgabe.
 * Durchgänge und Antworten werden 90 Tage nach dem Anlegen automatisch gelöscht (KEEP_DAYS).
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

const GA_VERSION = 2;
const KEEP_DAYS = 90;
const TIDY_EVERY = 3600;
const LATE_GRACE = 120;           // Sekunden Kulanz nach Zeitende bzw. Beenden, bevor eine Abgabe als verspätet gilt
const SESSION_DAYS = 90;
const MAX_FAILS = 25;             // Fehlversuche je Anschluss in 10 Minuten
const MAX_TESTS_PER_HOUR = 60;    // Durchgänge ohne Passwort, auf dem ganzen Server
const MAX_ROWS_PER_TEST = 300;
const MAX_ARBEIT_JSON = 250000;
const MAX_ANSWERS_JSON = 40000;
const MAX_LEFT = 60;
const MAX_BODY = 600000;
const MAX_DB_BYTES = 300000000;
const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
if ($method === 'OPTIONS') {
  http_response_code(204);
  exit;
}

/* ---------- Antworten ---------- */

function out(array $data)
{
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
  exit;
}

function fail($message)
{
  out(['ok' => false, 'error' => $message]);
}

/* ---------- Hilfen ---------- */

function txt($value, $max)
{
  if (is_int($value) || is_float($value)) {
    $value = (string) $value;
  }
  if (!is_string($value)) {
    return '';
  }
  return function_exists('mb_substr') ? mb_substr($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
}

function field($a, $key)
{
  return is_array($a) && array_key_exists($key, $a) ? $a[$key] : null;
}

function new_code()
{
  $alphabet = CODE_ALPHABET;
  $code = '';
  for ($i = 0; $i < 6; $i++) {
    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
  }
  return $code;
}

function jenc($v)
{
  return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/* ---------- Speicher ---------- */

function data_dir()
{
  static $found = null;
  if ($found !== null) {
    return $found;
  }
  $candidates = [
    [dirname(__DIR__) . DIRECTORY_SEPARATOR . 'grammarbeit-daten', false],
    [__DIR__ . DIRECTORY_SEPARATOR . 'grammarbeit-daten', true],
  ];
  foreach ($candidates as $c) {
    $dir = $c[0];
    if (!@is_dir($dir)) {
      @mkdir($dir, 0700, true);
    }
    if (@is_dir($dir) && @is_writable($dir)) {
      if ($c[1]) {
        $guard = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($guard)) {
          @file_put_contents($guard, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        }
      }
      $found = [$dir, $c[1]];
      return $found;
    }
  }
  $found = ['', false];
  return $found;
}

function sqlite_available()
{
  return class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true);
}

function db()
{
  static $pdo = null;
  if ($pdo !== null) {
    return $pdo;
  }
  if (!sqlite_available()) {
    fail('Auf diesem Webspace fehlt SQLite für PHP (PDO SQLite). Bitte einen Webspace mit SQLite verwenden.');
  }
  $dir = data_dir()[0];
  if ($dir === '') {
    fail('Kein beschreibbarer Datenordner. Bitte beim Webhoster die Schreibrechte prüfen.');
  }
  $pdo = new PDO('sqlite:' . $dir . DIRECTORY_SEPARATOR . 'grammarbeit.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  $pdo->exec('PRAGMA busy_timeout = 10000');
  $pdo->exec('PRAGMA journal_mode = WAL');
  $pdo->exec('PRAGMA secure_delete = ON');
  $pdo->exec("CREATE TABLE IF NOT EXISTS tests (id TEXT PRIMARY KEY, code TEXT NOT NULL UNIQUE, status TEXT NOT NULL DEFAULT 'waiting', title TEXT NOT NULL, opts_json TEXT NOT NULL, arbeit_json TEXT NOT NULL, minutes INTEGER NOT NULL DEFAULT 0, extra INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL, opened_at INTEGER, closed_at INTEGER)");
  $pdo->exec("CREATE TABLE IF NOT EXISTS rows (test_id TEXT NOT NULL, sub_id TEXT NOT NULL, kennung TEXT NOT NULL, joined_at INTEGER NOT NULL, saved_at INTEGER NOT NULL, started_at TEXT NOT NULL DEFAULT '', extra INTEGER NOT NULL DEFAULT 0, final INTEGER NOT NULL DEFAULT 0, final_at INTEGER, auto TEXT NOT NULL DEFAULT '', late INTEGER NOT NULL DEFAULT 0, cur TEXT NOT NULL DEFAULT '', left_json TEXT NOT NULL DEFAULT '[]', answers_json TEXT NOT NULL DEFAULT '{}', review_json TEXT NOT NULL DEFAULT '{}', PRIMARY KEY (test_id, sub_id))");
  $pdo->exec('CREATE TABLE IF NOT EXISTS sammlung (id TEXT PRIMARY KEY, titel TEXT NOT NULL, info TEXT NOT NULL, quelle_json TEXT NOT NULL, updated_at INTEGER NOT NULL)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS sessions (h TEXT PRIMARY KEY, until INTEGER NOT NULL)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS fails (ip TEXT NOT NULL, t INTEGER NOT NULL)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
  if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 2) {
    db_to_v2($pdo);
  }
  return $pdo;
}

/* Ab Version 2: Prüfsumme des Geräteschlüssels und ob der Durchgang mit Passwort angelegt wurde (gilt für alle älteren) */
function db_to_v2(PDO $pdo)
{
  $pdo->exec('BEGIN IMMEDIATE');
  try {
    $have = array_column($pdo->query('PRAGMA table_info(tests)')->fetchAll(), 'name');
    if (!in_array('key_hash', $have, true)) {
      $pdo->exec("ALTER TABLE tests ADD COLUMN key_hash TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('pw', $have, true)) {
      $pdo->exec('ALTER TABLE tests ADD COLUMN pw INTEGER NOT NULL DEFAULT 1');
    }
    $pdo->exec('PRAGMA user_version = 2');
    $pdo->exec('COMMIT');
  } catch (Throwable $e) {
    $pdo->exec('ROLLBACK');
    throw $e;
  }
}

function one($sql, array $args)
{
  $st = db()->prepare($sql);
  $st->execute($args);
  $row = $st->fetch();
  $st->closeCursor();
  return $row;
}

function run($sql, array $args)
{
  $st = db()->prepare($sql);
  $st->execute($args);
  return $st->rowCount();
}

function db_too_big($limit = MAX_DB_BYTES)
{
  $dir = data_dir()[0];
  $file = $dir . DIRECTORY_SEPARATOR . 'grammarbeit.sqlite';
  return $dir !== '' && is_file($file) && filesize($file) > $limit;
}

/* Löscht Durchgänge samt Antworten KEEP_DAYS Tage nach dem Anlegen (die Sammlung bleibt – sie enthält keine Daten von Lernenden) – höchstens einmal pro Stunde geprüft.
   Läuft bei jeder Anfrage außer dem Selbsttest mit. Ein Fehler hier hält die eigentliche Anfrage nie auf. */
function tidy()
{
  try {
    $now = time();
    $last = one('SELECT v FROM meta WHERE k = ?', ['tidy_at']);
    if ($last && $now - (int) $last['v'] < TIDY_EVERY) {
      return;
    }
    run("INSERT OR IGNORE INTO meta (k, v) VALUES (?, '0')", ['tidy_at']);
    if (run('UPDATE meta SET v = ? WHERE k = ? AND CAST(v AS INTEGER) <= ?', [(string) $now, 'tidy_at', $now - TIDY_EVERY]) !== 1) {
      return;
    }
    $limit = $now - KEEP_DAYS * 86400;
    $pdo = db();
    $pdo->beginTransaction();
    run('DELETE FROM rows WHERE test_id IN (SELECT id FROM tests WHERE created_at < ?) OR test_id NOT IN (SELECT id FROM tests)', [$limit]);
    $gone = run('DELETE FROM tests WHERE created_at < ?', [$limit]);
    run('DELETE FROM sessions WHERE until < ?', [$now]);
    run('DELETE FROM fails WHERE t < ?', [$now - 86400]);
    $pdo->commit();
    if ($gone > 0) {
      $pdo->exec('PRAGMA wal_checkpoint(PASSIVE)');
    }
  } catch (Throwable $e) {
    try {
      if (db()->inTransaction()) {
        db()->rollBack();
      }
    } catch (Throwable $e2) {
    }
  }
}

/* ---------- Zugang der Lehrkraft: Passwort oder Schlüssel des Geräts ---------- */

function pw_file()
{
  return data_dir()[0] . DIRECTORY_SEPARATOR . 'passwort.php';
}

function pw_hash_stored()
{
  $f = pw_file();
  if (!is_file($f)) {
    return '';
  }
  $raw = (string) @file_get_contents($f);
  return preg_match('/\$[^\s\'"]{30,}/', $raw, $m) ? $m[0] : '';
}

function pw_write($password)
{
  $hash = password_hash($password, PASSWORD_DEFAULT);
  // beginnt mit exit, damit die Datei auch im Webordner nichts verrät
  if (@file_put_contents(pw_file(), "<?php exit; ?>\n" . $hash . "\n", LOCK_EX) === false) {
    fail('Das Passwort konnte nicht gespeichert werden. Bitte beim Webhoster die Schreibrechte prüfen.');
  }
  @chmod(pw_file(), 0600);
}

function pw_ok_format($p)
{
  return is_string($p) && strlen($p) >= 8 && strlen($p) <= 200;
}

function new_session()
{
  $token = bin2hex(random_bytes(24));
  run('INSERT INTO sessions (h, until) VALUES (?, ?)', [hash('sha256', $token), time() + SESSION_DAYS * 86400]);
  return $token;
}

/* Ist das Gerät mit Passwort angemeldet? Wer das Tool nutzt, bleibt es: Die Frist verlängert sich dabei von selbst. */
function is_teacher(array $d)
{
  $t = field($d, 'token');
  if (!is_string($t) || $t === '') {
    return false;
  }
  $h = hash('sha256', $t);
  $s = one('SELECT until FROM sessions WHERE h = ?', [$h]);
  if (!$s || (int) $s['until'] < time()) {
    return false;
  }
  if ((int) $s['until'] < time() + (SESSION_DAYS - 7) * 86400) {
    run('UPDATE sessions SET until = ? WHERE h = ?', [time() + SESSION_DAYS * 86400, $h]);
  }
  return true;
}

function need_teacher(array $d)
{
  if (!is_teacher($d)) {
    fail('Bitte neu anmelden.');
  }
}

function clean_key($k)
{
  return is_string($k) && preg_match('/^[A-Za-z0-9]{20,64}$/', $k) ? $k : '';
}

function key_ok(array $test, $key)
{
  $key = clean_key($key);
  return $key !== '' && $test['key_hash'] !== '' && hash_equals($test['key_hash'], hash('sha256', $key));
}

/* Durchgang für die Lehrkraft: mit dem Schlüssel des Geräts oder, wenn mit Passwort angelegt, mit Anmeldung */
function my_test(array $d)
{
  $test = test_by_id(field($d, 'testId'));
  if (!key_ok($test, field($d, 'key'))) {
    if ((int) $test['pw'] !== 1) {
      fail('Dieser Durchgang lässt sich nur auf dem Gerät öffnen, auf dem er angelegt wurde.');
    }
    need_teacher($d);
  }
  return $test;
}

function ip_key()
{
  $salt = one("SELECT v FROM meta WHERE k = 'salt'", []);
  if (!$salt) {
    run("INSERT OR IGNORE INTO meta (k, v) VALUES ('salt', ?)", [bin2hex(random_bytes(16))]);
    $salt = one("SELECT v FROM meta WHERE k = 'salt'", []);
  }
  return hash('sha256', $salt['v'] . (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''));
}

function action_setpw(array $d)
{
  if (pw_hash_stored() !== '') {
    fail('Es ist schon ein Passwort festgelegt.');
  }
  if (!pw_ok_format(field($d, 'password'))) {
    fail('Das Passwort braucht mindestens 8 Zeichen.');
  }
  pw_write($d['password']);
  run('DELETE FROM sessions', []);
  out(['ok' => true, 'token' => new_session()]);
}

function action_login(array $d)
{
  $ip = ip_key();
  $n = one('SELECT COUNT(*) AS n FROM fails WHERE ip = ? AND t > ?', [$ip, time() - 600]);
  if ((int) $n['n'] >= MAX_FAILS) {
    fail('Zu viele Fehlversuche. Bitte in 10 Minuten noch einmal versuchen.');
  }
  $h = pw_hash_stored();
  if ($h === '') {
    fail('Es ist noch kein Passwort festgelegt.');
  }
  $p = field($d, 'password');
  if (!is_string($p) || strlen($p) > 200 || !password_verify($p, $h)) {
    run('INSERT INTO fails (ip, t) VALUES (?, ?)', [$ip, time()]);
    usleep(600000);
    fail('Das Passwort stimmt nicht.');
  }
  out(['ok' => true, 'token' => new_session()]);
}

function action_chpw(array $d)
{
  need_teacher($d);
  if (!is_string(field($d, 'old')) || !password_verify($d['old'], pw_hash_stored())) {
    usleep(600000);
    fail('Das bisherige Passwort stimmt nicht.');
  }
  if (!pw_ok_format(field($d, 'password'))) {
    fail('Das Passwort braucht mindestens 8 Zeichen.');
  }
  pw_write($d['password']);
  run('DELETE FROM sessions', []);
  out(['ok' => true, 'token' => new_session()]);
}

/* ---------- Prüfen ---------- */

function clean_id($v)
{
  return is_string($v) && preg_match('/^[A-Z0-9]{4,16}$/', $v) ? $v : '';
}

function clean_sub($s)
{
  return is_string($s) && preg_match('/^[A-Z0-9]{8,32}$/', $s) ? $s : '';
}

function clean_kennung($k)
{
  $k = trim(txt($k, 12));
  return preg_match('/^[A-Za-z0-9ÄÖÜäöüß]{1,12}$/u', $k) ? $k : '';
}

function clean_left($list)
{
  $outList = [];
  if (!is_array($list)) {
    return $outList;
  }
  foreach (array_slice($list, 0, MAX_LEFT) as $l) {
    if (is_array($l)) {
      $outList[] = ['a' => txt(field($l, 'a'), 12), 't' => txt(field($l, 't'), 8)];
    }
  }
  return $outList;
}

/* JSON-Objekt der Seite als Text übernehmen (nur Größe und Lesbarkeit prüfen). Angezeigt wird überall maskiert. */
function clean_json($v, $max)
{
  if (!is_string($v) || strlen($v) > $max) {
    return null;
  }
  $o = json_decode($v);
  return is_object($o) ? jenc($o) : null;
}

/* Fassung für Lernende: ohne Lösungen, Punkte, Notenschlüssel und Hinweise */
function strip_arbeit($json, $withSolutions)
{
  $a = json_decode($json);
  if (!is_object($a)) {
    return null;
  }
  if ($withSolutions) {
    return $a;
  }
  unset($a->noten, $a->darstellung, $a->hinweise, $a->gesamt);
  if (isset($a->aufgaben) && is_array($a->aufgaben)) {
    foreach ($a->aufgaben as $t) {
      if (is_object($t)) {
        unset($t->loesung, $t->max);
      }
    }
  }
  return $a;
}

/* ---------- Zustand eines Durchgangs ---------- */

function test_by_id($id)
{
  $row = one('SELECT * FROM tests WHERE id = ?', [is_string($id) ? strtoupper(trim($id)) : '']);
  if (!$row) {
    fail('Diese Arbeit ist nicht bekannt.');
  }
  return $row;
}

function row_of($testId, $sub)
{
  return $sub === '' ? false : one('SELECT * FROM rows WHERE test_id = ? AND sub_id = ?', [$testId, $sub]);
}

/* Zeitende (Unix-Sekunden) – für alle, mit $mine einschließlich persönlicher Verlängerung */
function deadline_of(array $test, $mine = false)
{
  if (!$test['opened_at'] || (int) $test['minutes'] <= 0) {
    return null;
  }
  return (int) $test['opened_at'] + (int) $test['minutes'] * 60 + (int) $test['extra'] + ($mine ? (int) $mine['extra'] : 0);
}

function state_of(array $test, $mine = false)
{
  $s = [
    'status' => $test['status'],
    'openedAt' => $test['opened_at'] ? (int) $test['opened_at'] : null,
    'closedAt' => $test['closed_at'] ? (int) $test['closed_at'] : null,
    'deadline' => deadline_of($test, $mine),
    'now' => time(),
  ];
  if ($mine) {
    $s['rowFinal'] = (int) $mine['final'] === 1;
  }
  return $s;
}

function opts_of(array $test)
{
  $o = json_decode($test['opts_json'], true);
  return is_array($o) ? $o : [];
}

/* ---------- Aktionen der Lernenden ---------- */

function action_diag()
{
  if (!sqlite_available()) {
    fail('Auf diesem Webspace fehlt SQLite für PHP (PDO SQLite). Bitte einen Webspace mit SQLite verwenden.');
  }
  $d = data_dir();
  if ($d[0] === '') {
    fail('Kein beschreibbarer Datenordner. Bitte beim Webhoster die Schreibrechte prüfen.');
  }
  out(['ok' => true, 'service' => 'grammarbeit', 'version' => GA_VERSION, 'php' => PHP_VERSION, 'dataInWebroot' => $d[1], 'keepDays' => KEEP_DAYS, 'hasPassword' => pw_hash_stored() !== '']);
}

/* Über den Code gibt es nur die Eckdaten – Text und Aufgaben erst nach dem Start (action_load) */
function action_get_test($code)
{
  $code = strtoupper(trim(txt($code, 12)));
  $row = preg_match('/^[A-Z0-9]{4,12}$/', $code) ? one('SELECT * FROM tests WHERE code = ?', [$code]) : false;
  if (!$row) {
    fail('Keine Arbeit mit dem Code ' . $code);
  }
  $o = opts_of($row);
  $a = json_decode($row['arbeit_json']);
  out(array_merge(['ok' => true, 'test' => [
    'id' => $row['id'], 'code' => $row['code'], 'title' => $row['title'], 'idm' => txt(field($o, 'idm'), 8), 'art' => txt(field($o, 'art'), 12),
    'titel' => is_object($a) && isset($a->titel) ? txt($a->titel, 200) : '',
  ]], state_of($row)));
}

function action_state($testId, $sub)
{
  $t = test_by_id(txt($testId, 16));
  out(array_merge(['ok' => true], state_of($t, row_of($t['id'], clean_sub($sub)))));
}

function action_join(array $d)
{
  $test = test_by_id(field($d, 'testId'));
  $sub = clean_sub(field($d, 'subId'));
  $kennung = clean_kennung(field($d, 'kennung'));
  if ($sub === '' || $kennung === '') {
    fail('Kennung oder Kennzeichnung fehlt.');
  }
  $mine = row_of($test['id'], $sub);
  if (!$mine) {
    if ($test['status'] === 'closed') {
      fail('Diese Arbeit ist bereits beendet.');
    }
    make_row($test, $sub, $kennung);
  } elseif ((int) $mine['final'] === 0 && $mine['kennung'] !== $kennung) {
    run('UPDATE rows SET kennung = ? WHERE test_id = ? AND sub_id = ? AND final = 0', [$kennung, $test['id'], $sub]);
  }
  out(array_merge(['ok' => true], state_of($test, row_of($test['id'], $sub))));
}

function make_row(array $test, $sub, $kennung)
{
  $n = one('SELECT COUNT(*) AS n FROM rows WHERE test_id = ?', [$test['id']]);
  if ((int) $n['n'] >= MAX_ROWS_PER_TEST) {
    fail('Für diese Arbeit haben sich bereits sehr viele Geräte angemeldet.');
  }
  $now = time();
  run('INSERT OR IGNORE INTO rows (test_id, sub_id, kennung, joined_at, saved_at) VALUES (?, ?, ?, ?, ?)', [$test['id'], $sub, $kennung, $now, $now]);
}

/* Text und Aufgaben – nur für angemeldete Geräte und erst nach dem Start */
function action_load(array $d)
{
  $test = test_by_id(field($d, 'testId'));
  $mine = row_of($test['id'], clean_sub(field($d, 'subId')));
  if (!$mine) {
    fail('Dieses Gerät ist nicht angemeldet.');
  }
  if (!$test['opened_at']) {
    fail('Die Arbeitszeit hat noch nicht begonnen.');
  }
  $final = (int) $mine['final'] === 1;
  $probe = field(opts_of($test), 'art') === 'probe';
  $res = ['ok' => true, 'arbeit' => strip_arbeit($test['arbeit_json'], $probe && $final), 'loesungen' => $probe && $final, 'kennung' => $mine['kennung'], 'auto' => $mine['auto']];
  if (!$final || $probe) {
    $res['answers'] = json_decode($mine['answers_json']);
    $res['left'] = json_decode($mine['left_json'], true);
    $res['startedAt'] = $mine['started_at'];
  }
  out(array_merge($res, state_of($test, $mine)));
}

/* Zwischenstand oder endgültige Abgabe. Nach der endgültigen Abgabe ändern sich die Antworten nicht mehr –
   nur das Protokoll „Seite verlassen“ wird weiter ergänzt (die Lernenden schreiben ja noch im Heft). */
function action_save(array $d)
{
  $test = test_by_id(field($d, 'testId'));
  $sub = clean_sub(field($d, 'subId'));
  $kennung = clean_kennung(field($d, 'kennung'));
  if ($sub === '' || $kennung === '') {
    fail('Kennung oder Kennzeichnung fehlt.');
  }
  $answers = field($d, 'answers');
  $aj = jenc((object) (is_array($answers) ? $answers : []));
  if (!is_string($aj) || strlen($aj) > MAX_ANSWERS_JSON) {
    fail('Die Antworten sind zu umfangreich.');
  }
  $left = clean_left(field($d, 'left'));
  $final = !empty($d['final']);
  $now = time();
  $mine = row_of($test['id'], $sub);
  if (!$mine) {
    make_row($test, $sub, $kennung);
    $mine = row_of($test['id'], $sub);
  }
  $oldLeft = json_decode($mine['left_json'], true);
  $leftJson = count($left) >= (is_array($oldLeft) ? count($oldLeft) : 0) ? jenc($left) : $mine['left_json'];
  if ((int) $mine['final'] === 1 || !empty($d['onlyLeft'])) {
    run('UPDATE rows SET left_json = ?, saved_at = ? WHERE test_id = ? AND sub_id = ?', [$leftJson, $now, $test['id'], $sub]);
    out(array_merge(['ok' => true, 'final' => (int) $mine['final'] === 1], state_of($test, $mine)));
  }
  $started = txt(field($d, 'startedAt'), 40);
  // Automatische Abgabe eines iPads, obwohl inzwischen verlängert oder wieder geöffnet wurde: nur als Zwischenstand speichern
  $mein = deadline_of($test, $mine);
  if ($final && in_array(field($d, 'auto'), ['Zeit', 'beendet'], true) && $test['status'] === 'open' && ($mein === null || $mein > $now + 5)) {
    $final = false;
    $d['cur'] = '';
  }
  if (!$final) {
    run('UPDATE rows SET saved_at = ?, started_at = ?, cur = ?, left_json = ?, answers_json = ? WHERE test_id = ? AND sub_id = ? AND final = 0',
      [$now, $started, txt(field($d, 'cur'), 12), $leftJson, $aj, $test['id'], $sub]);
    out(array_merge(['ok' => true, 'final' => false], state_of($test, $mine)));
  }
  $auto = field($d, 'auto');
  $auto = in_array($auto, ['Zeit', 'beendet'], true) ? $auto : 'selbst';
  $limit = deadline_of($test, $mine);
  if ($test['status'] === 'closed' && $test['closed_at'] && ($limit === null || (int) $test['closed_at'] < $limit)) {
    $limit = (int) $test['closed_at'];
  }
  $late = $limit !== null && $now > $limit + LATE_GRACE ? 1 : 0;
  run('UPDATE rows SET saved_at = ?, started_at = ?, cur = ?, left_json = ?, answers_json = ?, final = 1, final_at = ?, auto = ?, late = ? WHERE test_id = ? AND sub_id = ? AND final = 0',
    [$now, $started, 'Abgabe', $leftJson, $aj, $now, $auto, $late, $test['id'], $sub]);
  out(array_merge(['ok' => true, 'final' => true, 'late' => (bool) $late], state_of($test, row_of($test['id'], $sub))));
}

/* ---------- Aktionen der Lehrkraft: Sammlung mit need_teacher, Durchgänge mit my_test ---------- */

function action_sammlung()
{
  $st = db()->query('SELECT id, titel, info, updated_at FROM sammlung ORDER BY updated_at DESC');
  $list = [];
  foreach ($st->fetchAll() as $r) {
    $list[] = ['id' => $r['id'], 'titel' => $r['titel'], 'info' => json_decode($r['info']), 'updatedAt' => (int) $r['updated_at']];
  }
  out(['ok' => true, 'list' => $list]);
}

function action_sammlung_save(array $d)
{
  $id = clean_id(field($d, 'id'));
  $json = clean_json(field($d, 'quelle'), MAX_ARBEIT_JSON);
  $info = clean_json(field($d, 'info'), 2000);
  if ($id === '' || $json === null || $info === null) {
    fail('Die Arbeit ist unvollständig oder zu groß.');
  }
  if (db_too_big()) {
    fail('Der Speicher ist voll. Bitte alte Arbeiten löschen.');
  }
  run('INSERT INTO sammlung (id, titel, info, quelle_json, updated_at) VALUES (?, ?, ?, ?, ?) ON CONFLICT(id) DO UPDATE SET titel = excluded.titel, info = excluded.info, quelle_json = excluded.quelle_json, updated_at = excluded.updated_at',
    [$id, txt(field($d, 'titel'), 160), $info, $json, time()]);
  out(['ok' => true, 'id' => $id]);
}

function action_sammlung_get(array $d)
{
  $r = one('SELECT * FROM sammlung WHERE id = ?', [clean_id(field($d, 'id'))]);
  if (!$r) {
    fail('Diese Arbeit liegt nicht (mehr) in der Sammlung.');
  }
  out(['ok' => true, 'id' => $r['id'], 'quelle' => json_decode($r['quelle_json'])]);
}

/* Durchgänge dieses Geräts ('mine': Liste aus id und key), mit Anmeldung dazu die der anderen angemeldeten Geräte.
   Meldet sich ein Gerät an, kommen seine bisherigen Durchgänge zu den gemeinsamen dazu. */
function action_tests(array $d)
{
  $teacher = is_teacher($d);
  $mine = field($d, 'mine');
  if (!$teacher && !is_array($mine)) {
    fail('Bitte neu anmelden.');
  }
  $own = [];
  foreach (array_slice(is_array($mine) ? array_values($mine) : [], 0, 300) as $m) {
    $t = one('SELECT id, key_hash, pw FROM tests WHERE id = ?', [clean_id(field($m, 'id'))]);
    if ($t && key_ok($t, field($m, 'key'))) {
      $own[$t['id']] = true;
      if ($teacher && (int) $t['pw'] !== 1) {
        run('UPDATE tests SET pw = 1 WHERE id = ?', [$t['id']]);
      }
    }
  }
  $st = db()->query('SELECT t.id, t.code, t.status, t.title, t.opts_json, t.minutes, t.created_at, t.pw, (SELECT COUNT(*) FROM rows r WHERE r.test_id = t.id) AS n FROM tests t ORDER BY t.created_at DESC, t.rowid DESC');
  $list = [];
  foreach ($st->fetchAll() as $r) {
    if (!isset($own[$r['id']]) && !($teacher && (int) $r['pw'] === 1)) {
      continue;
    }
    $list[] = ['id' => $r['id'], 'code' => $r['code'], 'status' => $r['status'], 'title' => $r['title'], 'opts' => json_decode($r['opts_json']), 'minutes' => (int) $r['minutes'], 'createdAt' => (int) $r['created_at'], 'n' => (int) $r['n'], 'pw' => (int) $r['pw'] === 1];
  }
  out(['ok' => true, 'list' => $list, 'keepDays' => KEEP_DAYS, 'teacher' => $teacher]);
}

function action_store(array $d)
{
  $teacher = is_teacher($d);
  $key = clean_key(field($d, 'key'));
  if (!$teacher && $key === '') {
    fail('Bitte neu anmelden.');
  }
  $id = clean_id(field($d, 'id'));
  $arbeit = clean_json(field($d, 'arbeit'), MAX_ARBEIT_JSON);
  $o = field($d, 'opts');
  if ($id === '' || $arbeit === null || !is_array($o)) {
    fail('Die Arbeit ist unvollständig oder zu groß.');
  }
  $exists = one('SELECT * FROM tests WHERE id = ?', [$id]);
  if ($exists) {
    if (!key_ok($exists, $key) && !($teacher && (int) $exists['pw'] === 1)) {
      fail('Das hat nicht geklappt. Bitte noch einmal versuchen.');
    }
    out(['ok' => true, 'code' => $exists['code']]);
  }
  // Ohne Passwort ist bei der Hälfte Schluss: So bleibt für die Sammlung immer Platz.
  if (db_too_big($teacher ? MAX_DB_BYTES : (int) (MAX_DB_BYTES / 2))) {
    fail('Der Speicher ist voll. Bitte alte Durchgänge löschen.');
  }
  if (!$teacher) {
    $n = one('SELECT COUNT(*) AS n FROM tests WHERE pw = 0 AND created_at > ?', [time() - 3600]);
    if ((int) $n['n'] >= MAX_TESTS_PER_HOUR) {
      fail('Gerade wurden sehr viele Durchgänge angelegt. Bitte später noch einmal versuchen oder mit Passwort anmelden.');
    }
  }
  $title = txt(field($d, 'title'), 80);
  $opts = jenc([
    'idm' => in_array(field($o, 'idm'), ['nr', 'libe', 'ini'], true) ? $o['idm'] : 'libe',
    'art' => field($o, 'art') === 'probe' ? 'probe' : 'ka',
    'arbeitTitel' => txt(field($o, 'arbeitTitel'), 160),
  ]);
  for ($i = 0; $i < 25; $i++) {
    $code = new_code();
    if (one('SELECT 1 AS x FROM tests WHERE code = ?', [$code])) {
      continue;
    }
    run('INSERT INTO tests (id, code, status, title, opts_json, arbeit_json, minutes, created_at, key_hash, pw) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
      [$id, $code, 'waiting', $title !== '' ? $title : 'Grammarbeit', $opts, $arbeit, max(0, min(240, (int) field($d, 'minutes'))), time(), $key !== '' ? hash('sha256', $key) : '', $teacher ? 1 : 0]);
    out(['ok' => true, 'code' => $code]);
  }
  fail('Es wurde kein freier Code gefunden. Bitte erneut versuchen.');
}

function action_results(array $d)
{
  $test = my_test($d);
  $st = db()->prepare('SELECT * FROM rows WHERE test_id = ? ORDER BY joined_at, rowid');
  $st->execute([$test['id']]);
  $list = [];
  foreach ($st->fetchAll() as $r) {
    $left = json_decode($r['left_json'], true);
    $list[] = [
      'subId' => $r['sub_id'], 'kennung' => $r['kennung'], 'joinedAt' => (int) $r['joined_at'], 'savedAt' => (int) $r['saved_at'],
      'startedAt' => $r['started_at'], 'extra' => (int) $r['extra'], 'final' => (bool) $r['final'], 'finalAt' => $r['final_at'] ? (int) $r['final_at'] : null,
      'auto' => $r['auto'], 'late' => (bool) $r['late'], 'cur' => $r['cur'], 'left' => is_array($left) ? $left : [],
      'answers' => json_decode($r['answers_json']), 'review' => json_decode($r['review_json']),
    ];
  }
  $res = ['ok' => true, 'testId' => $test['id'], 'code' => $test['code'], 'title' => $test['title'], 'opts' => opts_of($test), 'minutes' => (int) $test['minutes'],
    'rows' => $list, 'createdAt' => (int) $test['created_at'], 'deleteAt' => (int) $test['created_at'] + KEEP_DAYS * 86400];
  if (!empty($d['mitArbeit'])) {
    $res['arbeit'] = json_decode($test['arbeit_json']);
  }
  out(array_merge($res, state_of($test)));
}

function action_start(array $d)
{
  $test = my_test($d);
  run("UPDATE tests SET status = 'open', opened_at = ? WHERE id = ? AND status = 'waiting'", [time(), $test['id']]);
  out(array_merge(['ok' => true], state_of(test_by_id($test['id']))));
}

function minutes_in(array $d)
{
  return max(1, min(120, (int) field($d, 'minutes')));
}

/* Gibt endgültige Abgaben wieder frei, die nur durch Zeitende bzw. Beenden entstanden sind und jetzt wieder Zeit haben */
function release_auto(array $test, array $modes)
{
  $st = db()->prepare('SELECT * FROM rows WHERE test_id = ? AND final = 1');
  $st->execute([$test['id']]);
  $n = 0;
  foreach ($st->fetchAll() as $r) {
    $dl = deadline_of($test, $r);
    if (in_array($r['auto'], $modes, true) && ($dl === null || $dl > time())) {
      $n += run("UPDATE rows SET final = 0, final_at = NULL, auto = '', late = 0 WHERE test_id = ? AND sub_id = ?", [$test['id'], $r['sub_id']]);
    }
  }
  return $n;
}

function action_extend(array $d)
{
  $test = my_test($d);
  $sec = minutes_in($d) * 60;
  if ($test['status'] !== 'open' || deadline_of($test) === null) {
    fail('Verlängern geht nur, solange die Arbeit mit Zeitlimit läuft.');
  }
  $sub = clean_sub(field($d, 'subId'));
  if ($sub !== '') {
    $mine = row_of($test['id'], $sub);
    if (!$mine) {
      fail('Dieses Gerät ist nicht angemeldet.');
    }
    $base = max(deadline_of($test, $mine), time());
    run('UPDATE rows SET extra = extra + ? WHERE test_id = ? AND sub_id = ?', [$base + $sec - deadline_of($test, $mine), $test['id'], $sub]);
  } else {
    $base = max(deadline_of($test), time());
    run('UPDATE tests SET extra = extra + ? WHERE id = ?', [$base + $sec - deadline_of($test), $test['id']]);
  }
  $test = test_by_id($test['id']);
  $n = release_auto($test, ['Zeit']);
  out(array_merge(['ok' => true, 'released' => $n], state_of($test)));
}

function action_close(array $d)
{
  $test = my_test($d);
  if (empty($d['open'])) {
    run("UPDATE tests SET status = 'closed', closed_at = ? WHERE id = ? AND status != 'closed'", [time(), $test['id']]);
    out(array_merge(['ok' => true], state_of(test_by_id($test['id']))));
  }
  run("UPDATE tests SET status = 'open', closed_at = NULL, opened_at = COALESCE(opened_at, ?) WHERE id = ?", [time(), $test['id']]);
  $test = test_by_id($test['id']);
  $dl = deadline_of($test);
  $want = time() + minutes_in($d) * 60;
  if ($dl !== null && $dl < $want) {
    run('UPDATE tests SET extra = extra + ? WHERE id = ?', [$want - $dl, $test['id']]);
    $test = test_by_id($test['id']);
  }
  $n = release_auto($test, ['beendet', 'Zeit']);
  out(array_merge(['ok' => true, 'released' => $n], state_of($test)));
}

function action_row(array $d)
{
  $test = my_test($d);
  $sub = clean_sub(field($d, 'subId'));
  $mine = row_of($test['id'], $sub);
  if (!$mine) {
    fail('Diese Abgabe gibt es nicht (mehr).');
  }
  $op = field($d, 'op');
  if ($op === 'rename') {
    $k = clean_kennung(field($d, 'kennung'));
    if ($k === '') {
      fail('Bitte nur Buchstaben und Ziffern verwenden.');
    }
    run('UPDATE rows SET kennung = ? WHERE test_id = ? AND sub_id = ?', [$k, $test['id'], $sub]);
  } elseif ($op === 'delete') {
    run('DELETE FROM rows WHERE test_id = ? AND sub_id = ?', [$test['id'], $sub]);
  } elseif ($op === 'release') {
    if ($test['status'] !== 'open') {
      fail('Bitte zuerst die Arbeit wieder öffnen.');
    }
    $dl = deadline_of($test, $mine);
    $want = time() + minutes_in($d) * 60;
    if ($dl !== null && $dl < $want) {
      run('UPDATE rows SET extra = extra + ? WHERE test_id = ? AND sub_id = ?', [$want - $dl, $test['id'], $sub]);
    }
    run("UPDATE rows SET final = 0, final_at = NULL, auto = '', late = 0 WHERE test_id = ? AND sub_id = ?", [$test['id'], $sub]);
  } elseif ($op === 'review') {
    $r = clean_json(field($d, 'review'), 20000);
    if ($r === null) {
      fail('Die Korrektur konnte nicht gelesen werden.');
    }
    run('UPDATE rows SET review_json = ? WHERE test_id = ? AND sub_id = ?', [$r, $test['id'], $sub]);
  } else {
    fail('Unbekannte Aktion.');
  }
  out(['ok' => true]);
}

/* Antwortdatei eines iPads, das nicht senden konnte */
function action_import(array $d)
{
  $test = my_test($d);
  $sub = clean_sub(field($d, 'subId'));
  $kennung = clean_kennung(field($d, 'kennung'));
  $answers = field($d, 'answers');
  if ($sub === '' || $kennung === '' || !is_array($answers) || strlen((string) jenc((object) $answers)) > MAX_ANSWERS_JSON) {
    fail('Die Datei passt nicht zu dieser Arbeit.');
  }
  $mine = row_of($test['id'], $sub);
  if ($mine && (int) $mine['final'] === 1) {
    fail('Diese Abgabe ist schon da.');
  }
  if (!$mine) {
    make_row($test, $sub, $kennung);
  }
  $t = (int) field($d, 'finalAt');
  run("UPDATE rows SET answers_json = ?, left_json = ?, final = 1, final_at = ?, auto = 'Datei' WHERE test_id = ? AND sub_id = ?",
    [jenc((object) $answers), jenc(clean_left(field($d, 'left'))), $t > 0 ? $t : time(), $test['id'], $sub]);
  out(['ok' => true]);
}

function action_delete(array $d)
{
  $test = my_test($d);
  $pdo = db();
  $pdo->beginTransaction();
  run('DELETE FROM rows WHERE test_id = ?', [$test['id']]);
  run('DELETE FROM tests WHERE id = ?', [$test['id']]);
  $pdo->commit();
  out(['ok' => true]);
}

/* ---------- Verteiler ---------- */

try {
  if ($method === 'GET') {
    if (isset($_GET['code'])) {
      tidy();
      action_get_test($_GET['code']);
    }
    if (isset($_GET['state'])) {
      tidy();
      action_state($_GET['state'], isset($_GET['sub']) ? $_GET['sub'] : '');
    }
    action_diag();
  }
  if ($method !== 'POST') {
    fail('Diese Anfrageart wird nicht unterstützt.');
  }
  $raw = file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
  if (!is_string($raw) || $raw === '') {
    fail('Die Anfrage ist leer.');
  }
  if (strlen($raw) > MAX_BODY) {
    fail('Die Anfrage ist zu groß.');
  }
  $d = json_decode($raw, true);
  if (!is_array($d)) {
    fail('Die Anfrage ist ungültig.');
  }
  $action = field($d, 'action');
  tidy();
  switch ($action) {
    case 'join': action_join($d);
    case 'load': action_load($d);
    case 'save': action_save($d);
    case 'setpw': action_setpw($d);
    case 'login': action_login($d);
    case 'chpw': action_chpw($d);
    // Durchgänge: Den Zugang prüft jede Aktion selbst (my_test)
    case 'tests': action_tests($d);
    case 'store': action_store($d);
    case 'results': action_results($d);
    case 'start': action_start($d);
    case 'extend': action_extend($d);
    case 'close': action_close($d);
    case 'row': action_row($d);
    case 'import': action_import($d);
    case 'delete': action_delete($d);
  }
  need_teacher($d);
  switch ($action) {
    case 'check': out(['ok' => true]);
    case 'logout':
      run('DELETE FROM sessions WHERE h = ?', [hash('sha256', $d['token'])]);
      out(['ok' => true]);
    case 'sammlung': action_sammlung();
    case 'sammlung_save': action_sammlung_save($d);
    case 'sammlung_get': action_sammlung_get($d);
    case 'sammlung_delete':
      run('DELETE FROM sammlung WHERE id = ?', [clean_id(field($d, 'id'))]);
      out(['ok' => true]);
  }
  fail('Unbekannte Aktion.');
} catch (Throwable $e) {
  error_log('Grammarbeit: ' . $e->getMessage());
  fail('Serverfehler. Bitte noch einmal versuchen.');
}
