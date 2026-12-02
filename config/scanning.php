<?php

return ['reservations_enabled' => env('SCANNING_RESERVATIONS_ENABLED', env('APP_ENV', 'production') === 'local')];
