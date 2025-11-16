<?php
// sample-project/index.php
$dbconf = require __DIR__ . '/config.php';
$pdo = null;
try {
    $dsn = "mysql:host={$dbconf['host']};port={$dbconf['port']};dbname={$dbconf['name']}";
    $pdo = new PDO($dsn, $dbconf['user'], $dbconf['pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
} catch (Exception $e) {
    $pdo = null;
}
?>
<!doctype html>
<html>
  <head><meta charset="utf-8"><title>Sample App</title></head>
  <body>
    <h1>Sample PHP App</h1>
    <?php if ($pdo): ?>
      <p>Database connection OK.</p>
      <?php
        $stmt = $pdo->query("SELECT NOW() as now");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
      ?>
      <p>Server time from DB: <?= htmlentities($row['now']) ?></p>
    <?php else: ?>
      <p style="color:darkred">Database connection failed. Check config.</p>
    <?php endif; ?>
    <p><a href="src/hello.php">Hello page</a></p>
  </body>
</html>
