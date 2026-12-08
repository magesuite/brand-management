<?php

namespace MageSuite\BrandManagement\Plugin\Framework\UrlInterface;

class CanonicalUrlFix
{
    const ROUTE_BRAND_OVERVIEW_PAGE = 'brands/index/all';

    protected \MageSuite\BrandManagement\Helper\Configuration $configuration;

    protected \Magento\Framework\Registry $registry;

    public function __construct(
        \MageSuite\BrandManagement\Helper\Configuration $configuration,
        \Magento\Framework\Registry $registry
    ) {
        $this->configuration = $configuration;
        $this->registry = $registry;
    }

    public function afterGetUrl(\Magento\Framework\UrlInterface $subject, $result, $routePath = null, $routeParams = null)
    {
        return $this->fixUrl($result, $routeParams);
    }

    protected function fixUrl($url, $routeParams = null)
    {
        /** @var \MageSuite\BrandManagement\Model\Brands $currentBrand */
        $currentBrand = $this->registry->registry('current_brand');

        if (str_contains($url, self::ROUTE_BRAND_OVERVIEW_PAGE)) {
            $url = str_replace(self::ROUTE_BRAND_OVERVIEW_PAGE, $this->configuration->getRouteToBrand(), $url);

            return $url;
        }

        if ($currentBrand && str_contains($url, '/index/index/brand/')) {
            $brandName = rawurlencode($currentBrand->getBrandName());
            $oldUrl = 'brands/index/index/brand/' . $brandName;
            $newUrl = sprintf('%s/%s', $this->configuration->getRouteToBrand(), $currentBrand->getBrandUrlKey());
            $pattern = '~^([^?#]*/)' . preg_quote($oldUrl, '~') . '/([^?#]+)(?:\?([^#]*))?(#.*)?$~';

            if (preg_match($pattern, $url, $matches)) {
                $parameters = explode('/', trim($matches[2], '/'));
                $query = [];

                for ($i = 0; $i < count($parameters); $i += 2) {
                    $query[rawurldecode($parameters[$i])] = rawurldecode($parameters[$i + 1] ?? '');
                }

                $escape = !empty($routeParams['_escape']);
                $queryString = $matches[3] ?? '';
                parse_str($escape ? str_replace('&amp;', '&', $queryString) : $queryString, $currentQuery);
                $query = array_replace($query, $currentQuery);
                $queryOverrides = $routeParams['_query'] ?? [];

                if (is_array($queryOverrides)) {
                    foreach ($queryOverrides as $key => $value) {
                        if ($value === null) {
                            unset($query[$key]);
                        }
                    }
                }

                $query = http_build_query($query, '', $escape ? '&amp;' : '&', PHP_QUERY_RFC3986);

                return $matches[1] . $newUrl . '/' . ($query !== '' ? '?' . $query : '') . ($matches[4] ?? '');
            }

            $url = str_replace($oldUrl, $newUrl, $url);
        }

        return $url;
    }
}
