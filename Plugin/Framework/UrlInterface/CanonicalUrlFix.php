<?php

declare(strict_types=1);

namespace MageSuite\BrandManagement\Plugin\Framework\UrlInterface;

class CanonicalUrlFix
{
    public const ROUTE_BRAND_OVERVIEW_PAGE = 'brands/index/all';

    public function __construct(
        protected \MageSuite\BrandManagement\Helper\Configuration $configuration,
        protected \Magento\Framework\Registry $registry,
        protected \Laminas\Stdlib\ParametersFactory $parametersFactory
    ) {
    }

    public function afterGetUrl(\Magento\Framework\UrlInterface $subject, string $result, ?string $routePath = null, mixed $routeParams = null): string
    {
        return $this->fixUrl($result, is_array($routeParams) ? $routeParams : []);
    }

    protected function fixUrl(string $url, array $routeParams = []): string
    {
        $currentBrand = $this->registry->registry('current_brand');

        if (str_contains($url, self::ROUTE_BRAND_OVERVIEW_PAGE)) {
            return str_replace(self::ROUTE_BRAND_OVERVIEW_PAGE, $this->configuration->getRouteToBrand(), $url);
        }

        if (!$currentBrand || !str_contains($url, '/index/index/brand/')) {
            return $url;
        }

        return $this->moveRouteParametersToQuery($url, $currentBrand, $routeParams) ?? str_replace($this->getBrandRoutePath($currentBrand), $this->getCanonicalBrandPath($currentBrand), $url);
    }

    protected function moveRouteParametersToQuery(string $url, \Magento\Framework\DataObject $brand, array $routeParams): ?string
    {
        $pattern = sprintf('~^([^?#]*/)%s/([^?#]+)(?:\?([^#]*))?(#.*)?$~', preg_quote($this->getBrandRoutePath($brand), '~'));

        if (!preg_match($pattern, $url, $matches)) {
            return null;
        }

        $isEscaped = !empty($routeParams['_escape']);
        $query = array_replace($this->getRouteParametersQuery($matches[2]), $this->parseQueryString($matches[3] ?? '', $isEscaped));
        $query = $this->removeClearedParameters($query, $routeParams['_query'] ?? []);
        $queryString = http_build_query($query, '', $isEscaped ? '&amp;' : '&', PHP_QUERY_RFC3986);
        $queryPart = $queryString !== '' ? sprintf('?%s', $queryString) : '';

        return sprintf('%s%s/%s%s', $matches[1], $this->getCanonicalBrandPath($brand), $queryPart, $matches[4] ?? '');
    }

    protected function getBrandRoutePath(\Magento\Framework\DataObject $brand): string
    {
        return sprintf('brands/index/index/brand/%s', rawurlencode((string)$brand->getBrandName()));
    }

    protected function getCanonicalBrandPath(\Magento\Framework\DataObject $brand): string
    {
        return sprintf('%s/%s', $this->configuration->getRouteToBrand(), $brand->getBrandUrlKey());
    }

    protected function getRouteParametersQuery(string $routeParametersPath): array
    {
        $pairs = array_map(
            fn(array $parameter): string => sprintf('%s=%s', $parameter[0], $parameter[1] ?? ''),
            array_chunk(explode('/', trim($routeParametersPath, '/')), 2)
        );

        return $this->parseQueryString(str_replace('+', '%2B', implode('&', $pairs)), false);
    }

    protected function parseQueryString(string $queryString, bool $isEscaped): array
    {
        $parameters = $this->parametersFactory->create();
        $parameters->fromString($isEscaped ? str_replace('&amp;', '&', $queryString) : $queryString);

        return $parameters->toArray();
    }

    protected function removeClearedParameters(array $query, mixed $queryOverrides): array
    {
        if (!is_array($queryOverrides)) {
            return $query;
        }

        return array_diff_key($query, array_filter($queryOverrides, 'is_null'));
    }
}
