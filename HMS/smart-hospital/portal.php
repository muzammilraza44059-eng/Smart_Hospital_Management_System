<?php

$query = $_SERVER['QUERY_STRING'] ?? '';
$destination = '../portal.php' . ($query !== '' ? '?' . $query : '');
header('Location: ' . $destination);
exit;

?>