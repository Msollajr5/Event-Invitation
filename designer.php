<?php
// Legacy card designer redirect -> Invitation Studio
$eventId = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
$target = 'invitation_studio.php' . ($eventId > 0 ? '?event_id=' . $eventId : '');
header('Location: ' . $target, true, 302);
exit;
