<?php
// config/pusherconfig.php
return [
    'app_id' => getenv('PUSHER_APP_ID') ?: '',
    'key' => getenv('PUSHER_KEY') ?: '',
    'secret' => getenv('PUSHER_SECRET') ?: '',
    'cluster' => getenv('PUSHER_CLUSTER') ?: 'ap1'
];
