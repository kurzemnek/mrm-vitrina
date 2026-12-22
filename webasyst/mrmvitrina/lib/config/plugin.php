<?php

return array(
    'name' => 'MRM-Витрина (llms.txt, Schema.org и склейка YCLID/UTM)',
    'description' => 'Автогенерация /llms.txt для ИИ-поиска, товарная разметка JSON-LD и запись первого yclid/ClientID/UTM прямо в параметры заказа Shop-Script.',
    'img' => 'img/mrmvitrina.png',
    // Documented placeholder vendor slug; replace with numeric Webasyst developer ID upon Webasyst Store submission.
    'vendor' => 'kurzemnek',
    'version' => '1.0.0',
    'shop_settings' => true,
    'frontend' => true,
    'handlers' => array(
        'frontend_head' => 'frontendHead',
        'order_action.create' => 'orderActionCreate',
        'routing' => 'routing',
    ),
);
