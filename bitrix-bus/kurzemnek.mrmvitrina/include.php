<?php

use Bitrix\Main\Loader;

Loader::registerAutoLoadClasses(
    'kurzemnek.mrmvitrina',
    array(
        'Kurzemnek\\Mrmvitrina\\LlmsGenerator' => 'lib/LlmsGenerator.php',
        'Kurzemnek\\Mrmvitrina\\JsonLdBuilder' => 'lib/JsonLdBuilder.php',
        'Kurzemnek\\Mrmvitrina\\AttributionManager' => 'lib/AttributionManager.php',
        'Kurzemnek\\Mrmvitrina\\EventHandlers' => 'lib/EventHandlers.php',
    )
);
