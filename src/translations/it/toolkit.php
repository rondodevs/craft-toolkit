<?php

// The translations are in toolkit.json, shared with the CP app (app/utils/i18n.ts)
return json_decode(file_get_contents(__DIR__ . '/toolkit.json'), true, flags: JSON_THROW_ON_ERROR);
