<?php
// PIU Jakarta Open: data bersama untuk semua perangkat, disimpan di MySQL.
// Koneksi database dan password admin diatur di config.php.
if (!function_exists('mb_substr')) { function mb_substr($s, $a, $l = null) { return preg_replace('/[\x80-\xBF]+$/', '', substr($s, $a, $l ?? strlen($s))); } }
if (!function_exists('mb_strtolower')) { function mb_strtolower($s) { return strtolower($s); } }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out($x, $code = 200) { http_response_code($code); echo json_encode($x, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'post'], 405);
$in = json_decode(file_get_contents('php://input', false, null, 0, 3000000));
if (!is_object($in)) out(['error' => 'bad'], 400);
$str = function ($x, $max) { return is_string($x) ? mb_substr(trim($x), 0, $max) : ''; };

$cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) out(['error' => 'config'], 500);
$C = require $cfgFile;
try {
  $pdo = new PDO('mysql:host=' . $C['host'] . ';dbname=' . $C['name'] . ';charset=utf8mb4', $C['user'], $C['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
} catch (Exception $e) { out(['error' => 'db'], 500); }
$q = function ($sql, $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s; };
$now = gmdate('Y-m-d H:i:s');

// Tabel dibuat otomatis saat pertama kali dipakai (sama dengan install.sql)
if (!$q("SHOW TABLES LIKE 'piu_online_scores'")->fetch()) {
  if (!is_file(__DIR__ . '/install.sql')) out(['error' => 'install'], 500);
  foreach (preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/install.sql'))) as $sql) if (trim($sql) !== '') $pdo->exec($sql);
}

$get = function ($k, $def = null) use ($q) { $r = $q('SELECT v FROM piu_settings WHERE k = ?', [$k])->fetch(); return $r ? json_decode($r['v']) : $def; };
$set = function ($k, $v) use ($q, $now) { $q('REPLACE INTO piu_settings (k, v, updated_at) VALUES (?, ?, ?)', [$k, json_encode($v, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $now]); };

// Pindahkan data lama (piu-data.php dari versi tanpa MySQL) sekali saja, lalu simpan file itu sebagai cadangan
$old = __DIR__ . '/piu-data.php';
if (is_file($old) && !$q('SELECT 1 FROM piu_settings LIMIT 1')->fetch()) {
  $db = json_decode(substr(file_get_contents($old), strlen("<?php exit; ?>\n")));
  if (is_object($db)) {
    $pdo->beginTransaction();
    foreach (['real', 'sim', 'judges', 'judgeHash', 'regOpen'] as $k) if (isset($db->$k)) $set($k, $db->$k);
    foreach ($db->regs ?? [] as $r) {
      $ms = isset($r->members) && is_array($r->members) ? $r->members : [$r];
      $q('INSERT IGNORE INTO piu_registrations (id, cat, tag, cc, size, full_name, nick, gender, dob, email, wa, songs, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$r->id, $r->cat, $r->tag, $r->cc, count($ms), $ms[0]->full ?? '', $ms[0]->nick ?? '', $ms[0]->gender ?? '', ($ms[0]->dob ?? '') ?: '2000-01-01', $ms[0]->email ?? '', $ms[0]->wa ?? '',
         isset($r->songs) ? json_encode($r->songs, JSON_UNESCAPED_UNICODE) : null, isset($r->at) ? gmdate('Y-m-d H:i:s', strtotime($r->at)) : $now]);
      foreach ($ms as $i => $m) $q('INSERT IGNORE INTO piu_members (reg_id, pos, full_name, nick, gender, dob, email, wa) VALUES (?,?,?,?,?,?,?,?)',
        [$r->id, $i + 1, $m->full ?? '', $m->nick ?? '', $m->gender ?? '', ($m->dob ?? '') ?: '2000-01-01', $m->email ?? '', $m->wa ?? '']);
    }
    foreach ($db->scores ?? [] as $ses => $teams) foreach ($teams as $team => $js) foreach ($js as $judge => $v)
      $q('REPLACE INTO piu_judge_scores VALUES (?,?,?,?,?,?,?,?,?,?)', [$ses, $team, $judge, $v->d, $v->p, $v->a, $v->m, $v->e, $v->t, $now]);
    foreach ($db->oscores ?? [] as $k => $vals) { [$cat, $pl] = array_pad(explode('|', $k, 2), 2, '');
      $q('REPLACE INTO piu_online_scores VALUES (?,?,?,?,?,?,?)', [$k, $cat, $pl, json_encode($vals), count(array_filter($vals, function ($x) { return $x !== null; })), array_sum(array_map('intval', $vals)), $now]); }
    $pdo->commit();
    @rename($old, __DIR__ . '/piu-data-cadangan.php');
  }
}

$real = $get('real'); $judges = $get('judges', ['Juri 1', 'Juri 2', 'Juri 3']); $judgeHash = $get('judgeHash'); $regOpen = $get('regOpen', true) !== false;
$pw = isset($in->pw) && is_string($in->pw) ? $in->pw : '';
$isAdmin = $pw !== '' && hash_equals((string)$C['admin_pw'], $pw);
$judgeOk = $pw !== '' && $judgeHash && password_verify($pw, $judgeHash);
$a = isset($in->a) ? $in->a : '';
$age = function ($dob) { $d = DateTime::createFromFormat('!Y-m-d', $dob); return $d ? $d->diff(new DateTime('today'))->y : null; };

if ($a === 'login') {
  if (($in->role ?? '') === 'juri' && !$judgeHash) out(['error' => 'nojudgepw'], 400);
  $ok = ($in->role ?? '') === 'admin' ? $isAdmin : $judgeOk;
  out($ok ? ['ok' => true] : ['error' => 'pw'], $ok ? 200 : 401);
}

if ($a === 'get') {
  // Publik hanya melihat data yang tampil di website; email, WhatsApp, nama asli dan tanggal lahir hanya untuk admin.
  $members = [];
  foreach ($q('SELECT * FROM piu_members ORDER BY reg_id, pos')->fetchAll() as $m) $members[$m['reg_id']][] = $m;
  $regs = [];
  foreach ($q('SELECT * FROM piu_registrations ORDER BY created_at, id')->fetchAll() as $r) {
    $ms = array_map(function ($m) use ($age) { return ['full' => $m['full_name'], 'nick' => $m['nick'], 'gender' => $m['gender'], 'dob' => $m['dob'], 'age' => $age($m['dob']), 'email' => $m['email'], 'wa' => $m['wa']]; }, $members[$r['id']] ?? []);
    $songs = $r['songs'] !== null ? json_decode($r['songs']) : null;
    $regs[] = $isAdmin
      ? ['id' => $r['id'], 'cat' => $r['cat'], 'tag' => $r['tag'], 'cc' => $r['cc'], 'size' => (int)$r['size'], 'full' => $r['full_name'], 'nick' => $r['nick'], 'gender' => $r['gender'],
         'dob' => $r['dob'], 'age' => $age($r['dob']), 'email' => $r['email'], 'wa' => $r['wa'], 'members' => $ms, 'songs' => $songs, 'at' => $r['created_at']]
      : ['id' => $r['id'], 'cat' => $r['cat'], 'tag' => $r['tag'], 'cc' => $r['cc'], 'songs' => $songs, 'nicks' => implode(' / ', array_column($ms, 'nick')) ?: $r['nick']];
  }
  $scores = new stdClass;
  foreach ($q('SELECT * FROM piu_judge_scores')->fetchAll() as $s) {
    $ses = (string)$s['session']; $t = $s['team']; $j = $s['judge'];
    if (!isset($scores->$ses)) $scores->$ses = new stdClass;
    if (!isset($scores->$ses->$t)) $scores->$ses->$t = new stdClass;
    $scores->$ses->$t->$j = ['d' => (int)$s['dance'], 'p' => (int)$s['performance'], 'a' => (int)$s['apparel'], 'm' => (int)$s['machine'], 'e' => +$s['evaluation'], 't' => +$s['total']];
  }
  $oscores = new stdClass;
  foreach ($q('SELECT k, scores FROM piu_online_scores')->fetchAll() as $o) { $k = $o['k']; $oscores->$k = json_decode($o['scores']); }
  out(['real' => $real, 'sim' => $isAdmin ? $get('sim') : null, 'regs' => $regs, 'judges' => $judges, 'scores' => $scores,
       'judgePw' => !!$judgeHash, 'regOpen' => $regOpen, 'oscores' => $oscores, 'admin' => $isAdmin]);
}

if ($a === 'reg') {
  if (!$regOpen) out(['error' => 'closed'], 403);
  $r = $in->reg ?? null;
  if (!is_object($r)) out(['error' => 'bad'], 400);
  // Kategori bawaan dipakai selama admin belum menyimpan pengaturan, supaya pendaftaran langsung jalan.
  $cats = $real && !empty($real->cats) ? $real->cats : json_decode('[{"name":"Speed Beginner","type":"se3"},{"name":"Speed Advanced","type":"de"},{"name":"Speed Expert","type":"de"},{"name":"Freestyle","type":"score"},{"name":"Co-op","type":"se"},{"name":"Freestyle Old School","type":"score"},{"name":"Speed Old School","type":"se"}]');
  $cat = $str($r->cat ?? '', 60);
  $c = null; foreach ($cats as $x) if (($x->name ?? '') === $cat) $c = $x;
  if (!$c) out(['error' => 'cat'], 400);
  $tag = str_replace(',', ' ', $str($r->tag ?? '', 40)); $cc = strtoupper($str($r->cc ?? '', 2));
  if ($tag === '') out(['error' => 'name'], 400);
  if (!preg_match('/^[A-Z]{2}$/', $cc)) out(['error' => 'cc'], 400);
  // Jenis formulir (sama dengan website): Co-op 2-5 orang, Old School solo + seri & lagu, Freestyle solo/duo, lainnya perorangan
  $n = mb_strtolower($cat);
  $kind = preg_match('/co-?op/', $n) ? 'coop' : (preg_match('/old ?school/', $n) && ($c->type ?? '') === 'score' ? 'old' : (($c->type ?? '') === 'score' ? 'fs' : 'solo'));
  $size = (int)($r->size ?? 1);
  $okSize = $kind === 'coop' ? ($size >= 2 && $size <= 5) : ($kind === 'fs' ? ($size === 1 || $size === 2) : $size === 1);
  $ms = isset($r->members) && is_array($r->members) ? $r->members : [$r];
  if (!$okSize || count($ms) !== $size) out(['error' => 'size'], 400);
  $members = [];
  foreach ($ms as $m) {
    if (!is_object($m)) out(['error' => 'bad'], 400);
    $full = $str($m->full ?? '', 80); $nick = $str($m->nick ?? '', 20);
    $gender = in_array($m->gender ?? '', ['L', 'P'], true) ? $m->gender : '';
    $email = $str($m->email ?? '', 120); $wa = $str($m->wa ?? '', 30);
    $dob = $str($m->dob ?? '', 10); $d = DateTime::createFromFormat('!Y-m-d', $dob);
    if ($full === '' || $nick === '' || $gender === '') out(['error' => 'name'], 400);
    if (!$d || $d->format('Y-m-d') !== $dob || $d > new DateTime('today')) out(['error' => 'dob'], 400);
    $y = $d->diff(new DateTime('today'))->y;
    if ($y < 4 || $y > 100) out(['error' => 'dob'], 400);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['error' => 'email'], 400);
    if (strlen(preg_replace('/\D/', '', $wa)) < 8) out(['error' => 'wa'], 400);
    $members[] = [$full, $nick, $gender, $dob, $email, $wa];
  }
  $songs = null;
  if (($kind === 'fs' || $kind === 'old') && isset($r->songs) && is_array($r->songs)) {
    $songs = [];
    foreach (array_slice($r->songs, 0, 2) as $s) {
      $src = $kind === 'old' ? $str($s->src ?? '', 40) : (($s->src ?? '') === 'UCS' ? 'UCS' : 'Original mesin');
      $songs[] = ['src' => $src, 'title' => $str($s->title ?? '', 80)];
    }
  }
  if ($kind === 'old' && (!$songs || $songs[0]['src'] === '' || $songs[0]['title'] === '')) out(['error' => 'song'], 400);

  // Kunci supaya cek kuota/duplikat dan penyimpanan tidak bertabrakan saat banyak orang daftar bersamaan
  if (!(int)$q("SELECT GET_LOCK('piu_reg', 10) l")->fetch()['l']) out(['error' => 'busy'], 503);
  try {
    if ((int)$q('SELECT COUNT(*) n FROM piu_registrations')->fetch()['n'] >= 3000) out(['error' => 'full'], 400);
    $max = (int)($c->max ?? 0); // kuota per kategori, 0 = tanpa batas
    if ($max > 0 && (int)$q('SELECT COUNT(*) n FROM piu_registrations WHERE cat = ?', [$cat])->fetch()['n'] >= $max) out(['error' => 'quota'], 409);
    foreach ($q('SELECT tag FROM piu_registrations WHERE cat = ?', [$cat])->fetchAll() as $x) if (mb_strtolower($x['tag']) === mb_strtolower($tag)) out(['error' => 'dup'], 409);
    $id = base_convert((string)time(), 10, 36) . bin2hex(random_bytes(3));
    $pdo->beginTransaction();
    $m0 = $members[0];
    $q('INSERT INTO piu_registrations (id, cat, tag, cc, size, full_name, nick, gender, dob, email, wa, songs, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$id, $cat, $tag, $cc, $size, $m0[0], $m0[1], $m0[2], $m0[3], $m0[4], $m0[5], $songs ? json_encode($songs, JSON_UNESCAPED_UNICODE) : null, $now]);
    foreach ($members as $i => $m) $q('INSERT INTO piu_members (reg_id, pos, full_name, nick, gender, dob, email, wa) VALUES (?,?,?,?,?,?,?,?)', array_merge([$id, $i + 1], $m));
    $pdo->commit();
  } finally { $q("SELECT RELEASE_LOCK('piu_reg')"); }
  out(['ok' => true]);
}

if ($a === 'score') {
  if (!$isAdmin && !$judgeOk) out(['error' => 'pw'], 401);
  $ses = (string)($in->ses ?? ''); $team = $str($in->team ?? '', 80); $judge = $str($in->judge ?? '', 60); $v = $in->v ?? null;
  if (!in_array($ses, ['1', '2'], true) || $team === '' || !in_array($judge, $judges, true) || !is_object($v)) out(['error' => 'bad'], 400);
  $lim = ['d' => 35, 'p' => 20, 'a' => 20, 'm' => 15, 'e' => 10]; $c = [];
  foreach ($lim as $k => $max) { $x = $v->$k ?? null; if (!is_numeric($x) || $x < 0 || $x > $max) out(['error' => 'bad'], 400); $c[$k] = $x + 0; }
  $q('REPLACE INTO piu_judge_scores VALUES (?,?,?,?,?,?,?,?,?,?)', [$ses, $team, $judge, $c['d'], $c['p'], $c['a'], $c['m'], $c['e'], array_sum($c), $now]);
  out(['ok' => true]);
}

if (!$isAdmin) out(['error' => 'pw'], 401);

if ($a === 'admin') {
  if (isset($in->real) && is_object($in->real)) $set('real', $in->real);
  if (isset($in->sim) && is_object($in->sim)) $set('sim', $in->sim);
  if (isset($in->judges) && is_array($in->judges)) $set('judges', array_values(array_filter(array_map(function ($j) use ($str) { return $str($j, 60); }, $in->judges))));
  if (isset($in->judgePwNew) && is_string($in->judgePwNew) && $in->judgePwNew !== '') $set('judgeHash', password_hash($in->judgePwNew, PASSWORD_DEFAULT));
  out(['ok' => true]);
}
if ($a === 'oscore') {
  // Skor lomba online per peserta: kunci "Kategori|Nama", maksimal 10 babak
  $key = $str($in->key ?? '', 140); $vals = $in->vals ?? null;
  if ($key === '' || !is_array($vals) || count($vals) > 10) out(['error' => 'bad'], 400);
  $clean = [];
  foreach ($vals as $v) { if ($v === null || $v === '') { $clean[] = null; continue; } if (!is_numeric($v) || $v < 0 || $v > 100000000) out(['error' => 'bad'], 400); $clean[] = (int)$v; }
  [$cat, $pl] = array_pad(explode('|', $key, 2), 2, '');
  $q('REPLACE INTO piu_online_scores VALUES (?,?,?,?,?,?,?)', [$key, $cat, $pl, json_encode($clean), count(array_filter($clean, function ($x) { return $x !== null; })), array_sum(array_map('intval', $clean)), $now]);
  out(['ok' => true]);
}
if ($a === 'regstatus') { $set('regOpen', !empty($in->open)); out(['ok' => true]); }
if ($a === 'delevent') {
  // Hapus event: pengaturan event dibuang, website kembali kosong. Pendaftar dan nilai tetap disimpan.
  $q("DELETE FROM piu_settings WHERE k = 'real'");
  out(['ok' => true]);
}
if ($a === 'delreg') {
  $q('DELETE FROM piu_registrations WHERE id = ?', [$str($in->id ?? '', 40)]); // anggota ikut terhapus (ON DELETE CASCADE)
  out(['ok' => true]);
}
out(['error' => 'action'], 400);
