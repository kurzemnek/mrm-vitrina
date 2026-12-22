<?php

return array(
    'enable_llms_txt' => array(
        'title' => 'Генерировать /llms.txt и /llms-full.txt',
        'description' => 'Автоматически публикует компактный индекс витрины (< 32 КБ) и полную товарную спецификацию для поисковых и торговых ИИ-агентов.',
        'control_type' => waHtmlControl::CHECKBOX,
        'value' => 1,
    ),
    'enable_jsonld' => array(
        'title' => 'Выводить микроразметку Schema.org JSON-LD',
        'description' => 'Добавляет граф Organization + Product + Offer в секцию <head> карточек товаров и страниц витрины.',
        'control_type' => waHtmlControl::CHECKBOX,
        'value' => 1,
    ),
    'enable_attribution' => array(
        'title' => 'Сквозная атрибуция заказов (YCLID / ClientID / UTM)',
        'description' => 'Сохраняет первый и последний источник визита в first-party cookie wa_mrm_attr_v1 и записывает параметры mrm_* в заказ Shop-Script для CRM и 1С.',
        'control_type' => waHtmlControl::CHECKBOX,
        'value' => 1,
    ),
    'brand_name' => array(
        'title' => 'Название бренда или организации',
        'description' => 'Оставьте пустым, чтобы использовать название магазина из общих настроек Shop-Script.',
        'control_type' => waHtmlControl::INPUT,
        'value' => '',
    ),
    'brand_description' => array(
        'title' => 'Описание организации и условий доставки',
        'description' => 'Краткая справка о специализации магазина, географии доставки и гарантии для заголовка /llms.txt и узла Organization в JSON-LD.',
        'control_type' => waHtmlControl::TEXTAREA,
        'value' => '',
    ),
    'llms_max_products' => array(
        'title' => 'Лимит товаров в компактном /llms.txt',
        'description' => 'Максимальное число приоритетных товаров в наличии для /llms.txt (итоговый размер жестко ограничен бюджетом 32 КБ).',
        'control_type' => waHtmlControl::INPUT,
        'value' => '120',
    ),
);
