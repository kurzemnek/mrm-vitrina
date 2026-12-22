<?php

class shopMrmvitrinaPluginFrontendLlmsController extends waController
{
    /**
     * When true, renders complete /llms-full.txt specification instead of compact <32 KiB /llms.txt.
     *
     * @var bool
     */
    protected $is_full = false;

    public function execute()
    {
        /** @var shopMrmvitrinaPlugin $plugin */
        $plugin = wa('shop')->getPlugin('mrmvitrina');
        if (!$plugin || !$plugin->isSettingEnabled('enable_llms_txt', true)) {
            throw new waException('Not found', 404);
        }

        if (!$this->is_full) {
            $reqUrl = (string) waRequest::server('REQUEST_URI', '', waRequest::TYPE_STRING);
            if (strpos($reqUrl, 'llms-full.txt') !== false) {
                $this->is_full = true;
            }
        }

        $shopInfo = $plugin->resolveShopInfo();
        $categories = $this->loadPublishedCategories($shopInfo['url']);
        $limit = $this->is_full ? 1000 : (int) $shopInfo['max_products'];
        $products = $this->loadPublishedProducts($shopInfo['url'], $categories, $limit);

        $body = shopMrmvitrinaPlugin::compileLlmsTxt(
            $shopInfo,
            $categories,
            $products,
            $this->is_full,
            shopMrmvitrinaPlugin::LLMS_MAX_BYTES
        );

        $response = $this->getResponse();
        if ($response) {
            $response->addHeader('Content-Type', 'text/plain; charset=utf-8');
            $response->addHeader('X-Content-Type-Options', 'nosniff');
            $response->addHeader('Cache-Control', 'public, max-age=900');
            $response->sendHeaders();
        }

        echo $body;
    }

    /**
     * Fetch published Shop-Script categories via shopCategoryModel.
     *
     * @param string $baseUrl
     * @return array
     */
    protected function loadPublishedCategories($baseUrl)
    {
        $result = array();
        if (!class_exists('shopCategoryModel')) {
            return $result;
        }

        try {
            $model = new shopCategoryModel();
            if (method_exists($model, 'getFullTree')) {
                $rows = $model->getFullTree('id, parent_id, depth, name, url, full_url, count, status', true);
            } else {
                $rows = $model->getByField('status', 1, true);
            }
        } catch (Exception $e) {
            return $result;
        }

        if (!is_array($rows)) {
            return $result;
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['status']) && (int) $row['status'] <= 0) {
                continue;
            }
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            $slug = !empty($row['full_url'])
                ? (string) $row['full_url']
                : (isset($row['url']) ? (string) $row['url'] : '');

            $catUrl = $baseUrl;
            if ($slug !== '') {
                try {
                    $catUrl = (string) wa()->getRouteUrl(
                        'shop/frontend/category',
                        array('category_url' => $slug),
                        true
                    );
                } catch (Exception $e) {
                    $catUrl = rtrim($baseUrl, '/') . '/category/' . ltrim($slug, '/') . '/';
                }
            }

            $result[$id] = array(
                'id' => $id,
                'name' => isset($row['name']) ? (string) $row['name'] : '',
                'depth' => isset($row['depth']) ? (int) $row['depth'] : 0,
                'count' => isset($row['count']) ? (int) $row['count'] : 0,
                'url' => $catUrl,
            );
        }

        return $result;
    }

    /**
     * Fetch published in-stock Shop-Script products via shopProductsCollection / shopProductModel.
     *
     * @param string $baseUrl
     * @param array  $categories
     * @param int    $limit
     * @return array
     */
    protected function loadPublishedProducts($baseUrl, array $categories, $limit)
    {
        $limit = max(1, min(1500, (int) $limit));
        $rawItems = array();

        if (class_exists('shopProductsCollection')) {
            try {
                $collection = new shopProductsCollection('search/status=1');
                if (method_exists($collection, 'orderBy')) {
                    $collection->orderBy('total_sales', 'DESC');
                }
                $fields = 'id,name,summary,description,price,compare_price,currency,url,category_id,sku_id,count,status,frontend_url';
                $rawItems = $collection->getProducts($fields, 0, $limit);
            } catch (Exception $e) {
                $rawItems = array();
            }
        }

        if (empty($rawItems) && class_exists('shopProductModel')) {
            try {
                $productModel = new shopProductModel();
                $rawItems = $productModel->select('*')
                    ->where('status = 1')
                    ->order('id ASC')
                    ->limit($limit)
                    ->fetchAll('id');
            } catch (Exception $e) {
                $rawItems = array();
            }
        }

        if (!is_array($rawItems)) {
            return array();
        }

        $products = array();
        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (isset($item['status']) && (int) $item['status'] <= 0) {
                continue;
            }
            if (array_key_exists('count', $item) && $item['count'] !== null && (float) $item['count'] <= 0) {
                continue;
            }

            $catId = isset($item['category_id']) ? (int) $item['category_id'] : 0;
            $catName = isset($categories[$catId]['name']) ? $categories[$catId]['name'] : '';

            $prodUrl = !empty($item['frontend_url']) ? (string) $item['frontend_url'] : '';
            if ($prodUrl === '') {
                $slug = isset($item['url']) ? (string) $item['url'] : '';
                if ($slug !== '') {
                    try {
                        $routeParams = array('product_url' => $slug);
                        if ($catId > 0 && !empty($categories[$catId]['url'])) {
                            $catSlug = trim(parse_url($categories[$catId]['url'], PHP_URL_PATH), '/');
                            if ($catSlug !== '') {
                                $routeParams['category_url'] = $catSlug;
                            }
                        }
                        $prodUrl = (string) wa()->getRouteUrl('shop/frontend/product', $routeParams, true);
                    } catch (Exception $e) {
                        $prodUrl = rtrim($baseUrl, '/') . '/' . ltrim($slug, '/') . '/';
                    }
                } else {
                    $prodUrl = $baseUrl;
                }
            } elseif (strpos($prodUrl, 'http') !== 0) {
                $prodUrl = rtrim($baseUrl, '/') . '/' . ltrim($prodUrl, '/');
            }

            $products[] = array(
                'id' => isset($item['id']) ? (int) $item['id'] : 0,
                'name' => isset($item['name']) ? (string) $item['name'] : '',
                'summary' => isset($item['summary']) ? (string) $item['summary'] : '',
                'description' => isset($item['description']) ? (string) $item['description'] : '',
                'price' => isset($item['price']) ? (float) $item['price'] : 0.0,
                'compare_price' => isset($item['compare_price']) ? (float) $item['compare_price'] : 0.0,
                'currency' => isset($item['currency']) ? (string) $item['currency'] : 'RUB',
                'category_id' => $catId,
                'category_name' => $catName,
                'sku' => isset($item['sku']) ? (string) $item['sku'] : '',
                'url' => $prodUrl,
            );
        }

        return $products;
    }
}
