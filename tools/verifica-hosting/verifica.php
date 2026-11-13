<?php

declare(strict_types=1);

/*
 * MyCms: script di verifica dell'hosting (fase F0, §3 e §13 del piano).
 *
 * Uso (dettagli in docs/02-verifica-hosting.md):
 *   1. imposta TOKEN qui sotto con una stringa casuale di almeno 16 caratteri;
 *   2. carica l'intera cartella verifica-hosting/ dentro htdocs via SFTP;
 *   3. apri https://<dominio>/verifica-hosting/verifica.php e inserisci il token;
 *   4. copia il report testuale in fondo alla pagina;
 *   5. elimina la cartella (anche con il pulsante in fondo al report).
 *
 * Lo script non modifica nulla in modo permanente: crea e cancella subito una cartella
 * e una tabella di prova. Non salva né mostra la password del database.
 */

const TOKEN = 'TOKEN DI VERIFICA DA CAMBIARE (almeno 16 caratteri)';
const USER_INI_MARKER = '1777';
const FILES = ['verifica.php', '.htaccess', '.user.ini', 'segreto.txt', 'statico.txt'];

// Sonde per le auto-richieste (mod_rewrite, mod_headers): non rivelano nulla.
if (isset($_GET['probe'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo $_GET['probe'] === 'rewrite' ? 'mycms-probe-rewrite' : 'mycms-probe';
    exit;
}

// Letto prima di ini_set(), che altrimenti falserebbe la verifica.
$initialDisplayErrors = ini_get('display_errors');
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}

// Solo lettere, cifre, "-" e "_": così un segnaposto (con spazi) non vale mai come token.
$configured = preg_match('/^[A-Za-z0-9_-]{16,}$/', TOKEN) === 1;
$authorized = $configured && hash_equals(TOKEN, post('token'));

// ---------------------------------------------------------------------------
// Form di accesso
// ---------------------------------------------------------------------------
if (!$authorized) {
    $error = '';
    if (!$configured) {
        $error = 'Token non configurato: imposta la costante TOKEN in verifica.php (almeno 16 caratteri tra lettere, cifre, - e _) e ricarica il file.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $error = 'Token non valido.';
        usleep(500000);
    }
    page('Verifica hosting MyCms', ($error !== '' ? '<p class="fail">' . h($error) . '</p>' : '') . <<<HTML
        <form method="post" autocomplete="off">
          <fieldset><legend>Accesso</legend>
            <label>Token <input type="password" name="token" required></label>
          </fieldset>
          <fieldset><legend>Database (facoltativo)</legend>
            <label>Host <input name="db_host"></label>
            <label>Porta <input name="db_port" value="3306"></label>
            <label>Nome database <input name="db_name"></label>
            <label>Utente <input name="db_user"></label>
            <label>Password <input type="password" name="db_password"></label>
          </fieldset>
          <fieldset><legend>Posta (facoltativo)</legend>
            <label>Invia un'email di prova a <input type="email" name="mail_to"></label>
            <label>Mittente (From) <input type="email" name="mail_from"></label>
          </fieldset>
          <button type="submit">Esegui la verifica</button>
        </form>
        HTML);
    exit;
}

// ---------------------------------------------------------------------------
// Auto-eliminazione
// ---------------------------------------------------------------------------
if (post('action') === 'elimina') {
    $left = [];
    foreach (FILES as $file) {
        $path = __DIR__ . '/' . $file;
        if (is_file($path) && !@unlink($path)) {
            $left[] = $file;
        }
    }
    $removed = $left === [] && @rmdir(__DIR__);
    page('Verifica hosting MyCms', $removed
        ? '<p class="ok">Cartella di verifica eliminata.</p>'
        : '<p class="fail">Eliminazione incompleta: rimuovi a mano la cartella ' . h(__DIR__) . '</p>');
    exit;
}

// ---------------------------------------------------------------------------
// Verifiche
// ---------------------------------------------------------------------------

/** @var array<string, list<array{0: string, 1: string, 2: string, 3: string}>> $sections */
$sections = [];

function add(string $section, string $status, string $item, string $value, string $note = ''): void
{
    global $sections;
    $sections[$section][] = [$status, $item, $value, $note];
}

function bytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return PHP_INT_MAX;
    }
    $n = (int) $value;

    return match (strtolower(substr($value, -1))) {
        'g' => $n * 1024 ** 3,
        'm' => $n * 1024 ** 2,
        'k' => $n * 1024,
        default => $n,
    };
}

function onOff(string|false $value): bool
{
    return in_array(strtolower((string) $value), ['1', 'on', 'yes', 'true'], true);
}

/** @return array{status: int, headers: string, body: string, error: string} */
function fetchUrl(string $url): array
{
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'headers' => '', 'body' => '', 'error' => 'curl non disponibile'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $error = curl_error($ch);
    if (!is_string($raw)) {
        return ['status' => 0, 'headers' => '', 'body' => '', 'error' => $error];
    }

    return ['status' => $status, 'headers' => substr($raw, 0, $headerSize), 'body' => substr($raw, $headerSize), 'error' => $error];
}

function tryEncode(string $function): bool
{
    if (!function_exists($function) || !function_exists('imagecreatetruecolor')) {
        return false;
    }
    $img = imagecreatetruecolor(16, 16);
    ob_start();
    try {
        $ok = @$function($img);
    } catch (Throwable) {
        $ok = false;
    }
    $data = (string) ob_get_clean();

    return $ok !== false && strlen($data) > 0;
}

// --- PHP --------------------------------------------------------------------
$s = 'PHP';
add($s, version_compare(PHP_VERSION, '8.4.0', '>=') ? 'ok' : 'fail', 'Versione', PHP_VERSION, 'richiesta ≥ 8.4');
add($s, 'info', 'SAPI', PHP_SAPI);
add($s, onOff(ini_get('opcache.enable')) ? 'ok' : 'warn', 'OPcache', onOff(ini_get('opcache.enable')) ? 'attivo' : 'non attivo');
foreach (['pdo_mysql', 'gd', 'intl', 'mbstring', 'fileinfo', 'exif', 'sodium', 'curl', 'zip', 'openssl', 'json', 'pdo_sqlite'] as $ext) {
    add($s, extension_loaded($ext) ? 'ok' : 'fail', "Estensione $ext", extension_loaded($ext) ? 'presente' : 'ASSENTE');
}
foreach (['imagick', 'apcu', 'redis'] as $ext) {
    add($s, 'info', "Estensione $ext", extension_loaded($ext) ? 'presente (non usata)' : 'assente (atteso)');
}
if (function_exists('gd_info')) {
    $gd = gd_info();
    add($s, 'info', 'Versione GD', (string) ($gd['GD Version'] ?? '?'));
}
foreach (['imagejpeg' => 'JPEG', 'imagepng' => 'PNG', 'imagegif' => 'GIF', 'imagewebp' => 'WebP', 'imageavif' => 'AVIF'] as $fn => $label) {
    $ok = tryEncode($fn);
    add($s, $ok ? 'ok' : ($label === 'AVIF' ? 'warn' : 'fail'), "Codifica $label con GD", $ok ? 'funziona' : 'non funziona');
}
add($s, function_exists('exif_read_data') ? 'ok' : 'fail', 'exif_read_data()', function_exists('exif_read_data') ? 'disponibile' : 'assente');
add($s, defined('PASSWORD_ARGON2ID') ? 'ok' : 'warn', 'Hash Argon2id', defined('PASSWORD_ARGON2ID') ? 'disponibile' : 'assente (si userà bcrypt)');

// --- Configurazione PHP -----------------------------------------------------
$s = 'Configurazione PHP';
$userIni = ini_get('max_input_vars') === USER_INI_MARKER;
add($s, $userIni ? 'ok' : 'fail', '.user.ini applicato', $userIni ? 'sì' : 'no', $userIni ? '' : 'se appena caricato, riprova dopo user_ini.cache_ttl = ' . ini_get('user_ini.cache_ttl') . ' s');
add($s, 'info', 'user_ini.filename', (string) ini_get('user_ini.filename'));
$mem = (string) ini_get('memory_limit');
add($s, bytes($mem) >= 256 * 1024 ** 2 ? 'ok' : 'warn', 'memory_limit', $mem, 'atteso ≥ 256M');
foreach (['upload_max_filesize', 'post_max_size'] as $key) {
    $v = (string) ini_get($key);
    add($s, bytes($v) >= 16 * 1024 ** 2 ? 'ok' : 'warn', $key, $v, 'atteso ≥ 16M (foto ≤ 2560 px)');
}
add($s, 'info', 'max_file_uploads', (string) ini_get('max_file_uploads'));
add($s, 'info', 'max_execution_time', (string) ini_get('max_execution_time'));
add($s, onOff($initialDisplayErrors) ? 'warn' : 'ok', 'display_errors', onOff($initialDisplayErrors) ? 'On' : 'Off', 'dopo .user.ini deve essere Off');
add($s, 'info', 'expose_php', onOff(ini_get('expose_php')) ? 'On' : 'Off', 'non modificabile da .user.ini: l’app rimuove X-Powered-By');
foreach (['session.use_strict_mode', 'session.cookie_httponly'] as $key) {
    add($s, onOff(ini_get($key)) ? 'ok' : 'warn', $key, onOff(ini_get($key)) ? 'On' : 'Off', 'dopo .user.ini deve essere On');
}
add($s, 'info', 'session.save_handler', (string) ini_get('session.save_handler'));
add($s, 'info', 'open_basedir', (string) ini_get('open_basedir') ?: '(nessuno)');
$disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));
add($s, 'info', 'disable_functions', $disabled === [] ? '(nessuna)' : implode(', ', $disabled));
foreach (['mail', 'set_time_limit', 'ini_set', 'header_remove', 'random_bytes'] as $fn) {
    if (in_array($fn, $disabled, true)) {
        add($s, 'fail', "Funzione $fn()", 'disabilitata');
    }
}
add($s, 'info', 'Fuso orario PHP', date_default_timezone_get() . ' · ' . date('Y-m-d H:i:s T'));

// --- Apache e .htaccess -----------------------------------------------------
$s = 'Apache e .htaccess';
$rewriteEnv = ($_SERVER['MYCMS_REWRITE'] ?? $_SERVER['REDIRECT_MYCMS_REWRITE'] ?? getenv('MYCMS_REWRITE') ?: '') === '1';
add($s, $rewriteEnv ? 'ok' : 'fail', '.htaccess letto + mod_rewrite', $rewriteEnv ? 'sì' : 'no', $rewriteEnv ? '' : 'AllowOverride non consente RewriteRule, o mod_rewrite assente');
add($s, 'info', 'SERVER_SOFTWARE', (string) ($_SERVER['SERVER_SOFTWARE'] ?? '?'));

$scheme = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' || onOff($_SERVER['HTTPS'] ?? '') ? 'https' : 'http';
$base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$probe = fetchUrl($base . '/verifica.php?probe=1');
if ($probe['status'] === 0) {
    add($s, 'warn', 'Auto-richiesta HTTP', 'non riuscita', $probe['error'] . ' · verifica a mano: ' . $base . '/rewrite-test e ' . $base . '/segreto.txt');
} else {
    $rewrite = fetchUrl($base . '/rewrite-test');
    add($s, $rewrite['body'] === 'mycms-probe-rewrite' ? 'ok' : 'fail', 'URL riscritto (/rewrite-test)', 'HTTP ' . $rewrite['status']);
    $header = stripos($probe['headers'], 'x-mycms-verifica:') !== false;
    add($s, $header ? 'ok' : 'warn', 'mod_headers (Header set)', $header ? 'sì' : 'no', $header ? '' : 'gli header di sicurezza andranno impostati da PHP');
    $static = fetchUrl($base . '/statico.txt');
    $expires = (bool) preg_match('/^(expires:|cache-control:.*max-age=)/mi', $static['headers']);
    add($s, $expires ? 'ok' : 'warn', 'mod_expires (cache dei file statici)', $expires ? 'sì' : 'no', $expires ? 'si usa per assets/ e media/' : 'senza mod_headers né mod_expires assets/ e media/ restano senza Cache-Control');
    $denied = fetchUrl($base . '/segreto.txt');
    add($s, $denied['status'] === 403 ? 'ok' : 'fail', 'Require all denied', 'HTTP ' . $denied['status'], 'atteso 403: serve a proteggere app/ e storage/ se stanno in htdocs');
    $hsts = stripos($probe['headers'], 'strict-transport-security:') !== false;
    add($s, 'info', 'HSTS già impostato dal proxy', $hsts ? 'sì' : 'no');
}

// --- Reverse proxy ----------------------------------------------------------
$s = 'Reverse proxy';
$remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
add($s, str_starts_with($remote, '127.') ? 'ok' : 'warn', 'REMOTE_ADDR', $remote, 'atteso 127.0.0.x (TRUSTED_PROXIES=127.0.0.0/8)');
foreach (['HTTPS', 'SERVER_PORT', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_FORWARDED_PORT', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED', 'HTTP_HOST'] as $key) {
    add($s, 'info', $key, isset($_SERVER[$key]) ? (string) $_SERVER[$key] : '(assente)');
}
$xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
$xffMasked = implode(', ', array_map(static fn(string $ip): string => preg_replace('/[0-9a-f]+$/i', '*', trim($ip)) ?? '', explode(',', $xff)));
add($s, $xff !== '' ? 'ok' : 'fail', 'HTTP_X_FORWARDED_FOR', $xff !== '' ? $xffMasked : '(assente)', 'ultimo gruppo mascherato; serve per IP reale, log e rate limit');

// --- Filesystem -------------------------------------------------------------
$s = 'Filesystem';
$docroot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)), '/');
$parent = dirname($docroot);
add($s, 'info', 'DOCUMENT_ROOT', $docroot);
add($s, 'info', 'Cartella dello script', __DIR__);

function writeTest(string $dir): string
{
    if (!@is_dir($dir)) {
        return 'non accessibile (open_basedir?)';
    }
    $probe = $dir . '/mycms-verifica-' . bin2hex(random_bytes(4));
    if (!@mkdir($probe, 0o750)) {
        return 'non scrivibile';
    }
    $ok = @file_put_contents($probe . '/prova.txt', 'ok') === 2 && @file_get_contents($probe . '/prova.txt') === 'ok';
    @unlink($probe . '/prova.txt');
    @rmdir($probe);

    return $ok ? 'scrivibile' : 'cartella creata ma file non scrivibile';
}

$parentResult = writeTest($parent);
add($s, $parentResult === 'scrivibile' ? 'ok' : 'warn', 'Cartella sopra htdocs (' . $parent . ')', $parentResult, $parentResult === 'scrivibile' ? 'layout preferito: app/ e storage/ fuori da htdocs' : 'layout alternativo: tutto in htdocs, protetto da .htaccess');
$docResult = writeTest($docroot);
add($s, $docResult === 'scrivibile' ? 'ok' : 'fail', 'htdocs (per media/)', $docResult);
$tmp = sys_get_temp_dir();
add($s, writeTest($tmp) === 'scrivibile' ? 'ok' : 'warn', 'Cartella temporanea (' . $tmp . ')', writeTest($tmp));
add($s, 'info', 'upload_tmp_dir', (string) ini_get('upload_tmp_dir') ?: '(default)');
$free = @disk_free_space($docroot);
add($s, 'info', 'Spazio libero', $free !== false ? round($free / 1024 ** 3, 1) . ' GB' : 'non rilevabile');

// --- Posta ------------------------------------------------------------------
$s = 'Posta';
$mailAvailable = function_exists('mail') && !in_array('mail', $disabled, true);
add($s, $mailAvailable ? 'ok' : 'fail', 'mail()', $mailAvailable ? 'disponibile' : 'non disponibile');
add($s, 'info', 'sendmail_path', (string) ini_get('sendmail_path'));
$mailTo = post('mail_to');
if ($mailAvailable && filter_var($mailTo, FILTER_VALIDATE_EMAIL) !== false) {
    $mailFrom = post('mail_from');
    $headers = filter_var($mailFrom, FILTER_VALIDATE_EMAIL) !== false ? ['From' => $mailFrom] : [];
    $sent = @mail($mailTo, '[MyCms] Prova di invio', "Email di prova inviata dallo script di verifica dell'hosting.\n", $headers);
    add($s, $sent ? 'ok' : 'fail', 'Invio di prova', $sent ? 'accettato da sendmail (controlla la casella)' : 'rifiutato');
}

// --- Database ---------------------------------------------------------------
$s = 'Database';
if (post('db_host') === '') {
    add($s, 'info', 'Verifica', 'saltata (host non indicato)');
} elseif (!extension_loaded('pdo_mysql')) {
    add($s, 'fail', 'Verifica', 'impossibile: pdo_mysql assente');
} else {
    $t0 = microtime(true);
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', post('db_host'), (int) (post('db_port') ?: 3306), post('db_name')),
            post('db_user'),
            post('db_password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5],
        );
        add($s, 'ok', 'Connessione', round((microtime(true) - $t0) * 1000) . ' ms');
        $q = static fn(string $sql): string => (string) $pdo->query($sql)->fetchColumn();
        $version = $q('SELECT VERSION()');
        add($s, version_compare($version, '8.0.0', '>=') ? 'ok' : 'fail', 'Versione', $version, 'richiesta ≥ 8.0');
        $sqlMode = $q('SELECT @@SESSION.sql_mode');
        add($s, str_contains($sqlMode, 'STRICT_TRANS_TABLES') ? 'ok' : 'warn', 'sql_mode', $sqlMode, 'l’app imposterà comunque la modalità strict sulla sessione');
        add($s, 'info', 'character_set_server / collation', $q('SELECT @@character_set_server') . ' / ' . $q('SELECT @@collation_server'));
        add($s, 'info', 'time_zone / system_time_zone', $q('SELECT @@time_zone') . ' / ' . $q('SELECT @@system_time_zone'));
        add($s, 'info', 'innodb_ft_min_token_size', $q('SELECT @@innodb_ft_min_token_size'), 'parole più corte non sono indicizzate dal FULLTEXT');
        add($s, 'info', 'max_allowed_packet', round((int) $q('SELECT @@max_allowed_packet') / 1024 ** 2, 1) . ' MB');
        $t1 = microtime(true);
        $pdo->query('SELECT 1');
        add($s, 'info', 'Latenza di una query', round((microtime(true) - $t1) * 1000, 1) . ' ms', 'conta per il TTFB < 300 ms con ≤ 4 query');
        $grants = $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
        add($s, 'info', 'Privilegi', implode(' | ', array_map('strval', $grants)));

        $table = 'mycms_verifica_' . bin2hex(random_bytes(3));
        $steps = [
            'CREATE TABLE (InnoDB, utf8mb4, FULLTEXT, JSON)' => "CREATE TABLE `$table` (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, body TEXT NOT NULL, meta JSON NULL, FULLTEXT KEY ft_body (body)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'INSERT con emoji e JSON' => "INSERT INTO `$table` (body, meta) VALUES ('Viaggio in moto sulle Dolomiti 🏍️', JSON_OBJECT('k', 'v'))",
            'ALTER TABLE ADD COLUMN' => "ALTER TABLE `$table` ADD COLUMN extra INT NULL",
            'CREATE INDEX' => "CREATE INDEX idx_extra ON `$table` (extra)",
        ];
        try {
            foreach ($steps as $label => $sql) {
                $pdo->exec($sql);
                add($s, 'ok', $label, 'riuscito');
            }
            $emoji = $q("SELECT body FROM `$table` LIMIT 1");
            add($s, str_contains($emoji, '🏍️') ? 'ok' : 'fail', 'Round-trip utf8mb4', str_contains($emoji, '🏍️') ? 'emoji preservate' : 'emoji perse');
            $matches = $q("SELECT COUNT(*) FROM `$table` WHERE MATCH(body) AGAINST('+moto +dolomiti' IN BOOLEAN MODE)");
            add($s, $matches === '1' ? 'ok' : 'warn', 'Ricerca FULLTEXT boolean mode', $matches . ' risultati', 'atteso 1');
        } catch (PDOException $e) {
            add($s, 'fail', 'Test DDL/DML', 'errore', $e->getMessage());
        } finally {
            try {
                $pdo->exec("DROP TABLE IF EXISTS `$table`");
                add($s, 'ok', 'DROP TABLE', 'tabella di prova rimossa');
            } catch (PDOException $e) {
                add($s, 'fail', 'DROP TABLE', "rimuovi a mano la tabella $table", $e->getMessage());
            }
        }
        add($s, 'info', 'Ora UTC del DB', $q('SELECT UTC_TIMESTAMP()'));
    } catch (PDOException $e) {
        add($s, 'fail', 'Connessione', 'non riuscita', $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// Report
// ---------------------------------------------------------------------------
$labels = ['ok' => 'OK', 'warn' => 'ATTENZIONE', 'fail' => 'ERRORE', 'info' => 'INFO'];
$totals = ['ok' => 0, 'warn' => 0, 'fail' => 0, 'info' => 0];
$html = '';
$text = 'Verifica hosting MyCms · ' . gmdate('Y-m-d H:i') . " UTC\n";
foreach ($sections as $title => $rows) {
    $html .= '<h2>' . h($title) . '</h2><table><tbody>';
    $text .= "\n== $title\n";
    foreach ($rows as [$status, $item, $value, $note]) {
        $totals[$status]++;
        $html .= '<tr class="' . $status . '"><td>' . $labels[$status] . '</td><th scope="row">' . h($item) . '</th><td>' . h($value) . '</td><td>' . h($note) . '</td></tr>';
        $text .= sprintf("[%s] %s: %s%s\n", $labels[$status], $item, $value, $note !== '' ? " ($note)" : '');
    }
    $html .= '</tbody></table>';
}
$summary = sprintf('%d OK · %d attenzione · %d errori', $totals['ok'], $totals['warn'], $totals['fail']);
$text = "Esito: $summary\n" . $text;
$h = h(...);

page('Verifica hosting MyCms', '<p class="summary">' . h($summary) . '</p>' . $html . <<<HTML
    <h2>Report da copiare</h2>
    <p>Il report non contiene password. Controlla comunque che non ci siano dati che non vuoi condividere.</p>
    <textarea readonly rows="20">{$h($text)}</textarea>
    <form method="post">
      <input type="hidden" name="token" value="{$h(post('token'))}">
      <input type="hidden" name="action" value="elimina">
      <button type="submit" class="danger">Elimina la cartella di verifica dal server</button>
    </form>
    HTML);

function page(string $title, string $body): void
{
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($title) . '</title><style>'
        . 'body{font:15px/1.5 system-ui,sans-serif;max-width:70rem;margin:2rem auto;padding:0 1rem;color:#1d1d1f}'
        . 'table{border-collapse:collapse;width:100%;margin-bottom:1rem}td,th{border-bottom:1px solid #ddd;padding:.35rem .5rem;text-align:left;vertical-align:top;word-break:break-word}'
        . 'th{font-weight:600}tr.ok td:first-child,.ok{color:#1e7b34}tr.warn td:first-child{color:#8a5a00}tr.fail td:first-child,.fail{color:#b3261e}tr.info td:first-child{color:#5f6368}'
        . 'td:first-child{font-weight:700;white-space:nowrap}fieldset{margin-bottom:1rem}label{display:block;margin:.4rem 0}input{margin-left:.5rem}'
        . 'textarea{width:100%;font:13px monospace}.summary{font-size:1.2rem;font-weight:700}button{padding:.5rem 1rem;font-size:1rem}.danger{margin-top:1rem;background:#b3261e;color:#fff;border:0}'
        . '</style></head><body><h1>' . h($title) . '</h1>' . $body . '</body></html>';
}
