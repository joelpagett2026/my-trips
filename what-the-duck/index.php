<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$settings = dirname(rtrim($_SERVER['DOCUMENT_ROOT'], '/\\')) . '/what-the-duck-config.php';
$config = is_file($settings) ? require $settings : [];
$hostHash = $config['host_password_hash'] ?? '';
$database = $config['database'] ?? dirname($settings) . '/what-the-duck.sqlite';
$isHostPage = isset($_GET['host']);
if ($isHostPage) header('Referrer-Policy: no-referrer');
if ($isHostPage || $_SERVER['REQUEST_METHOD'] === 'POST') {
    session_name('what_the_duck');
    session_set_cookie_params(['path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/', 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Strict']);
    // Use this app's URL as the cookie path so the site login stays independent.
    session_start();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
$host = !empty($_SESSION['duck_host']);
$error = '';
$state = ['started' => 0, 'players' => []];
$setup = is_string($hostHash) && $hostHash !== '';
function esc(string|int $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function whole(string $key, int $min, int $max): int {
    $value = filter_input(INPUT_POST, $key, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($value === false || $value === null) throw new DomainException('Check the numbers and try again.');
    return $value;
}
if ($setup) {
    try {
        $db = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec('CREATE TABLE IF NOT EXISTS hunt (id INTEGER PRIMARY KEY CHECK(id=1), started INTEGER NOT NULL);
            INSERT OR IGNORE INTO hunt VALUES (1,0);
            CREATE TABLE IF NOT EXISTS players (id INTEGER PRIMARY KEY, name TEXT NOT NULL COLLATE NOCASE UNIQUE);
            CREATE TABLE IF NOT EXISTS scores (id INTEGER PRIMARY KEY, request TEXT NOT NULL UNIQUE, player INTEGER NOT NULL, small INTEGER NOT NULL, large INTEGER NOT NULL, bonus INTEGER NOT NULL, challenge TEXT NOT NULL)');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) throw new DomainException('Refresh this page and try again.');
            $action = $_POST['action'] ?? '';
            if ($action === 'unlock') {
                if (!password_verify((string)($_POST['access_key'] ?? ''), $hostHash)) {
                    usleep(350000);
                    throw new DomainException('This dashboard link couldn’t be verified.');
                }
                session_regenerate_id(true);
                $_SESSION['duck_host'] = true;
            } elseif (!$host) {
                throw new DomainException('Open your private dashboard link first.');
            } elseif ($action === 'logout') {
                unset($_SESSION['duck_host']);
                session_regenerate_id(true);
            } elseif ($action === 'start') {
                $db->prepare('UPDATE hunt SET started=? WHERE id=1 AND started=0')->execute([time()]);
            } elseif ($action === 'reset_timer') {
                $db->prepare('UPDATE hunt SET started=? WHERE id=1 AND started>0')->execute([time()]);
            } elseif ($action === 'player') {
                $name = trim((string)($_POST['name'] ?? ''));
                if (!preg_match('/^[\p{L}\p{N} .’!&_-]{1,32}$/u', $name)) throw new DomainException('Use 1–32 letters, numbers or simple punctuation.');
                $stmt = $db->prepare('INSERT OR IGNORE INTO players(name) VALUES(?)');
                $stmt->execute([$name]);
                if (!$stmt->rowCount()) throw new DomainException('That name is already on the board.');
            } elseif ($action === 'score') {
                $player = whole('player', 1, PHP_INT_MAX);
                $small = whole('small', -1000, 1000);
                $large = whole('large', -1000, 1000);
                $bonus = whole('bonus', -1000, 1000);
                $challenge = trim((string)($_POST['challenge'] ?? ''));
                $request = (string)($_POST['request'] ?? '');
                if (!preg_match('/^[a-f0-9]{32}$/D', $request) || strlen($challenge) > 160 || ($bonus !== 0 && $challenge === '') || (!$small && !$large && !$bonus)) {
                    throw new DomainException('Enter a score change and name the challenge if awarding bonus points.');
                }
                $stmt = $db->prepare('INSERT OR IGNORE INTO scores(request,player,small,large,bonus,challenge)
                    SELECT ?,id,?,?,?,? FROM players WHERE id=? AND EXISTS (SELECT 1 FROM hunt WHERE started>0)
                    AND COALESCE((SELECT SUM(small) FROM scores WHERE player=players.id),0)+?>=0
                    AND COALESCE((SELECT SUM(large) FROM scores WHERE player=players.id),0)+?>=0
                    AND COALESCE((SELECT SUM(bonus) FROM scores WHERE player=players.id),0)+?>=0');
                $stmt->execute([$request,$small,$large,$bonus,$challenge,$player,$small,$large,$bonus]);
                if (!$stmt->rowCount()) {
                    $prior = $db->prepare('SELECT 1 FROM scores WHERE request=?');
                    $prior->execute([$request]);
                    if (!$prior->fetchColumn()) throw new DomainException('Start the hunt first and check that player counts stay at or above zero.');
                }
            } else {
                throw new DomainException('Unknown action.');
            }
            header('Location: ?host', true, 303);
            exit;
        }
    } catch (DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('What The Duck: ' . $e->getMessage());
        $setup = false;
    }
    if ($setup) {
        $state['started'] = (int)$db->query('SELECT started FROM hunt WHERE id=1')->fetchColumn();
        $state['players'] = $db->query('SELECT p.id,p.name,COALESCE(SUM(s.small),0) AS small,COALESCE(SUM(s.large),0) AS large,
            COALESCE(SUM(s.bonus),0) AS bonus,COALESCE(SUM(s.small+s.large*10+s.bonus),0) AS total
            FROM players p LEFT JOIN scores s ON s.player=p.id GROUP BY p.id ORDER BY total DESC,p.name COLLATE NOCASE,p.id')->fetchAll();
    }
}
$end = $state['started'] ? $state['started'] + 43200 : 0;
if (isset($_GET['board'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$setup) http_response_code(503);
    echo json_encode($state + ['end' => $end, 'now' => time()], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$csrfField = '<input type="hidden" name="csrf" value="' . esc($_SESSION['csrf'] ?? '') . '">';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>What The Duck! | Lodge leaderboard</title>
<style>
:root{color-scheme:light;--forest:#102f23;--paper:#faf1dc;--yellow:#ffcd38;--ink:#142e23;font:16px/1.5 system-ui,sans-serif;background:var(--paper);color:var(--ink)}
*{box-sizing:border-box}body{margin:0}header{background:var(--yellow);text-align:center;padding:1rem 1rem 2rem;border-bottom:7px solid var(--forest)}
header img{display:block;width:min(235px,70vw);height:auto;margin:auto}header h1{font-size:clamp(2rem,6vw,3.3rem);line-height:1.1;margin:.35rem 0}header:has(img) h1{position:absolute;clip-path:inset(50%);width:1px;height:1px;overflow:hidden}header p{font-weight:800;margin:.2rem 0}
main{max-width:750px;margin:auto;padding:1.1rem 1rem 3rem}.rules{display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;margin:0 0 1rem}
.rules div,.panel{background:#fffaf0;border:1px solid #d9ccb2;border-radius:16px;padding:.85rem}.rules div{text-align:center}.rules strong{display:block}.rules span{font-size:.9rem}
.panel{padding:clamp(.8rem,4vw,1.5rem);margin-bottom:1rem}h2,h3{line-height:1.1;margin:.2rem 0 .8rem}#clock{display:inline-block;background:var(--forest);color:white;padding:.4rem .75rem;border-radius:2rem;font-weight:750;font-variant-numeric:tabular-nums;margin-bottom:.9rem}
table{border-collapse:collapse;width:100%;text-align:right;font-variant-numeric:tabular-nums}th,td{padding:.65rem .25rem;border-bottom:1px solid #e8dec9}th:first-child,td:first-child{text-align:center}th:nth-child(2),td:nth-child(2){text-align:left;overflow-wrap:anywhere}th:last-child,td:last-child{font-weight:850}tbody tr:first-child{background:#fff0bb}caption{position:absolute;clip-path:inset(50%)}
form{margin:.8rem 0}label{display:block;font-weight:650}input,button,select{font:inherit;padding:.65rem;border:1px solid #8c9d90;border-radius:8px;max-width:100%}input,select{width:100%;background:white;color:#142e23}button{background:var(--forest);color:white;font-weight:750;cursor:pointer;margin-top:.5rem}button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid #a04800;outline-offset:3px}.counts{display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;margin:.5rem 0}.error{color:#931a12}.muted{color:#3d554a}footer a{color:inherit;font-weight:650}dl{margin:0}dt{font-weight:800;margin-top:.65rem}dd{margin:0}
</style>
</head>
<body>
<header>
<?php if (is_file(__DIR__ . '/What-The-Duck-Logo.png')): ?><img src="What-The-Duck-Logo.png" alt="" width="1254" height="1254"><?php endif; ?>
<h1>What The Duck!</h1>
</header>
<main>
<section class="rules" aria-label="Duck points">
<div><strong>Small duck</strong><span>1 point each</span></div>
<div><strong>Large duck</strong><span>10 points each</span></div>
<div><strong>Coloured duck</strong><span>Mini-game</span></div>
</section>
<?php if (!$setup): ?><p class="panel" role="status">The leaderboard is awaiting setup.</p><?php endif; ?>
<section class="panel" aria-labelledby="board-title">
<h2 id="board-title">Leaderboard</h2>
<div id="clock"><?= !$end ? 'Waiting for the hunt to start' : ($end <= time() ? 'Hunt finished' : 'Hunt in progress') ?></div>
<div id="board">
<?php if (!$state['players']): ?><p>No players on the board yet.</p><?php else: ?>
<table><caption>Duck hunt standings</caption><thead><tr><th scope="col">#</th><th scope="col">Player</th><th scope="col">Small</th><th scope="col">Large</th><th scope="col">Bonus</th><th scope="col">Pts</th></tr></thead><tbody>
<?php $rank=0; $previous=null; foreach ($state['players'] as $index=>$row): if ($previous !== $row['total']) $rank=$index+1; $previous=$row['total']; ?>
<tr><td><?= $rank ?></td><td><?= esc($row['name']) ?></td><td><?= $row['small'] ?></td><td><?= $row['large'] ?></td><td><?= $row['bonus'] ?></td><td><?= $row['total'] ?></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?>
</div><p id="connection" class="muted" role="status" hidden>Couldn’t refresh. Displaying the last loaded scores.</p>
</section>
<section class="panel">
<h2>Found a coloured duck?</h2>
<p>Bring it to the host to find out which mini-game you’ve unlocked.</p>
</section>
<?php if ($isHostPage && $setup): ?>
<section class="panel" aria-labelledby="host-title"><h2 id="host-title">Host controls</h2>
<?php if ($error): ?><p class="error" role="alert"><?= esc($error) ?></p><?php endif; ?>
<?php if (!$host): ?>
<p id="dashboard-status" role="status">Open your private dashboard link to use these controls.</p>
<form id="dashboard-unlock" method="post" action="?host" hidden><?= $csrfField ?>
<input type="hidden" name="action" value="unlock">
<input type="hidden" name="access_key">
</form>
<?php else: ?>
<?php if (!$end): ?>
<form method="post" action="?host"><?= $csrfField ?><input type="hidden" name="action" value="start"><button>Start 12-hour hunt</button></form>
<?php else: ?>
<form id="reset-timer" method="post" action="?host"><?= $csrfField ?><input type="hidden" name="action" value="reset_timer"><button>Reset timer to 12 hours</button></form>
<?php endif; ?>
<form method="post" action="?host"><?= $csrfField ?><input type="hidden" name="action" value="player"><label>Player or team name<input name="name" maxlength="32" required></label><button>Add player</button></form>
<?php if ($end && $state['players']): ?>
<form method="post" action="?host"><?= $csrfField ?><input type="hidden" name="action" value="score"><input type="hidden" name="request" value="<?= bin2hex(random_bytes(16)) ?>">
<label>Player or team<select name="player"><?php foreach ($state['players'] as $row): ?><option value="<?= $row['id'] ?>"><?= esc($row['name']) ?></option><?php endforeach; ?></select></label>
<div class="counts"><label>Small<input name="small" type="number" min="-1000" max="1000" value="0" required></label><label>Large<input name="large" type="number" min="-1000" max="1000" value="0" required></label><label>Bonus<input name="bonus" type="number" min="-1000" max="1000" value="0" required></label></div>
<label>Challenge name <input name="challenge" maxlength="80" placeholder="e.g. Blue duck – Duck Dash"></label>
<p class="muted">Enter counts for a batch. Use negative numbers to correct scores. You can enter final counts after the timer ends.</p>
<button>Record score</button></form>
<?php endif; ?>
<form method="post" action="?host"><?= $csrfField ?><input type="hidden" name="action" value="logout"><button>Sign out</button></form>
<?php endif; ?></section>
<?php endif; ?>
<?php if ($isHostPage): ?><footer><a href="./">Back to leaderboard</a></footer><?php endif; ?>
</main>
<script>
document.querySelector('#reset-timer')?.addEventListener('submit', event => {
  if (!confirm('Reset the countdown to 12 hours? All scores will be kept.')) event.preventDefault();
});
if (location.hash.startsWith('#access=')) {
  const accessKey = location.hash.slice('#access='.length);
  history.replaceState(null, '', location.pathname + location.search);
  const unlock = document.querySelector('#dashboard-unlock');
  if (unlock && /^[a-f0-9]{36}$/.test(accessKey)) {
    document.querySelector('#dashboard-status').textContent = 'Opening your dashboard…';
    unlock.elements.access_key.value = accessKey;
    unlock.submit();
  }
}
let end = <?= $end ?>, offset = <?= time() ?> * 1000 - Date.now();
const clock = document.querySelector('#clock');
const board = document.querySelector('#board');
const connection = document.querySelector('#connection');
function tick() {
  if (!end) { clock.textContent = 'Waiting for the hunt to start'; return; }
  const left = Math.max(0, Math.ceil((end * 1000 - Date.now() - offset) / 1000));
  const time = [Math.floor(left / 3600), Math.floor(left / 60) % 60, left % 60].map(n => String(n).padStart(2, '0')).join(':');
  clock.textContent = left ? time + ' remaining' : 'Hunt finished';
}
function render(players) {
  if (!players.length) {
    const empty = document.createElement('p');
    empty.textContent = 'No players on the board yet.';
    board.replaceChildren(empty);
    return;
  }
  const table = document.createElement('table');
  table.createCaption().textContent = 'Duck hunt standings';
  const head = table.createTHead().insertRow();
  for (const heading of ['#', 'Player', 'Small', 'Large', 'Bonus', 'Pts']) {
    const th = document.createElement('th');
    th.scope = 'col';
    th.textContent = heading;
    head.append(th);
  }
  const rows = table.createTBody();
  let rank = 0;
  players.forEach((player, index) => {
    if (!index || player.total !== players[index - 1].total) rank = index + 1;
    const row = rows.insertRow();
    for (const value of [rank, player.name, player.small, player.large, player.bonus, player.total]) row.insertCell().textContent = value;
  });
  board.replaceChildren(table);
}
async function refresh() {
  try {
    const response = await fetch('?board', {cache:'no-store'});
    if (!response.ok) throw Error();
    const data = await response.json();
    end = data.end;
    offset = data.now * 1000 - Date.now();
    render(data.players);
    tick();
    connection.hidden = true;
  } catch { connection.hidden = false; }
  finally { setTimeout(refresh, 5000); }
}
tick();
setInterval(tick, 1000);
if (<?= $setup ? 'true' : 'false' ?>) setTimeout(refresh, 5000);
</script>
</body>
</html>
