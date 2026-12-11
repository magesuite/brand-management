<?php

declare(strict_types=1);

namespace MageSuite\BrandManagement\Test\Unit\Plugin\Framework\UrlInterface;

use Magento\Framework\DataObject;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\Url\QueryParamsResolver;
use Magento\Catalog\Model\Layer\Filter\AbstractFilter;
use Magento\Theme\Block\Html\Pager;
use MageSuite\BrandManagement\Model\Layer\Filter\Item;
use MageSuite\BrandManagement\Helper\Configuration;
use MageSuite\BrandManagement\Plugin\Framework\UrlInterface\CanonicalUrlFix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CanonicalUrlFixTest extends TestCase
{
    /**
     * @dataProvider urlProvider
     */
    #[DataProvider('urlProvider')]
    public function testCanonicalUrls(
        string $url,
        string $expected,
        string $route = 'brands',
        bool $hasBrand = true,
        string $brandName = 'Wilson',
        string $brandKey = 'Wilson',
        array $routeParams = []
    ): void {
        $configuration = $this->createStub(Configuration::class);
        $configuration->method('getRouteToBrand')->willReturn($route);
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturn(
            $hasBrand ? new DataObject(['brand_name' => $brandName, 'brand_url_key' => $brandKey]) : null
        );
        $plugin = new CanonicalUrlFix($configuration, $registry);

        $this->assertSame($expected, $plugin->afterGetUrl($this->createStub(UrlInterface::class), $url, '*/*/*', $routeParams));
    }

    public function testFilterItemRemovalPreservesNullAndEscaping(): void
    {
        $configuration = $this->createStub(Configuration::class);
        $configuration->method('getRouteToBrand')->willReturn('brands');
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturn(new DataObject([
            'brand_name' => 'Wilson', 'brand_url_key' => 'Wilson'
        ]));
        $plugin = new CanonicalUrlFix($configuration, $registry);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(function ($routePath = null, $routeParams = null) use ($plugin, $url) {
            if ($routePath !== '*/*/*') {
                return 'https://shop.test/brands/';
            }

            $this->assertSame(['price' => null], $routeParams['_query']);
            $this->assertTrue($routeParams['_escape']);
            $resolver = new QueryParamsResolver();
            $resolver->setQueryParams(['price' => null, 'person' => 'First Last', 'p' => 1]);
            $generatedUrl = 'https://shop.test/brands/index/index/brand/Wilson/price/0-11/?'
                . $resolver->getQuery($routeParams['_escape']);

            return $plugin->afterGetUrl($url, $generatedUrl, $routePath, $routeParams);
        });
        $filter = $this->createStub(AbstractFilter::class);
        $filter->method('getRequestVar')->willReturn('price');
        $item = new Item($url, $this->createStub(Pager::class), $registry, $configuration);
        $item->setFilter($filter);

        $this->assertSame(
            'https://shop.test/brands/Wilson?p=1&amp;person=First%20Last',
            $item->getRemoveUrl()
        );
    }

    public static function urlProvider(): array
    {
        $resolver = new QueryParamsResolver();
        $resolver->setQueryParams(['product_list_dir' => 'desc', 'product_list_order' => 'price']);
        $escapedSort = $resolver->getQuery(true);

        return [
            'escaped sorting from query resolver' => [
                'https://shop.test/brands/index/index/brand/Wilson/product_list_order/name/product_list_dir/asc/?' . $escapedSort,
                'https://shop.test/brands/Wilson/?product_list_order=price&amp;product_list_dir=desc',
                'brands', true, 'Wilson', 'Wilson', ['_escape' => true]
            ],
            'escaped pagination' => [
                'https://shop.test/brands/index/index/brand/Wilson/p/2/?p=3&amp;product_list_limit=24',
                'https://shop.test/brands/Wilson/?p=3&amp;product_list_limit=24',
                'brands', true, 'Wilson', 'Wilson', ['_escape' => true, '_query' => ['p' => 3]]
            ],
            'escaped filter link' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/?person=First+Last&amp;price=0-11',
                'https://shop.test/brands/Wilson/?price=0-11&amp;person=First%20Last',
                'brands', true, 'Wilson', 'Wilson', ['_escape' => true]
            ],
            'escape added separators with no input query' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/person/First%20Last/',
                'https://shop.test/brands/Wilson/?price=0-11&amp;person=First%20Last',
                'brands', true, 'Wilson', 'Wilson', ['_escape' => true]
            ],
            'remove filter with omitted query' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/',
                'https://shop.test/brands/Wilson/',
                'brands', true, 'Wilson', 'Wilson', ['_query' => ['price' => null], '_escape' => true]
            ],
            'remove filter preserves other filters' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/person/First%20Last/?p=1',
                'https://shop.test/brands/Wilson/?person=First%20Last&amp;p=1',
                'brands', true, 'Wilson', 'Wilson', ['_query' => ['price' => null], '_escape' => true]
            ],
            'clear all filters' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/person/First%20Last/?product_list_order=price',
                'https://shop.test/brands/Wilson/?product_list_order=price',
                'brands', true, 'Wilson', 'Wilson', ['_query' => ['price' => null, 'person' => null]]
            ],
            'sorting twice' => [
                'https://shop.test/brands/index/index/brand/Wilson/product_list_order/name/product_list_dir/asc/?product_list_order=price&product_list_dir=desc',
                'https://shop.test/brands/Wilson/?product_list_order=price&product_list_dir=desc'
            ],
            'stacked filters' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/?person=Firstname+Lastname&price=0-11',
                'https://shop.test/brands/Wilson/?price=0-11&person=Firstname%20Lastname'
            ],
            'pagination with custom route and store base' => [
                'https://shop.test/sub/en/brands/index/index/brand/Wilson/price/0-11/p/2/?p=3&product_list_limit=24#products',
                'https://shop.test/sub/en/manufacturers/Wilson/?price=0-11&p=3&product_list_limit=24#products',
                'manufacturers'
            ],
            'encoded route values without query' => [
                'https://shop.test/brands/index/index/brand/Wilson/person/First%20Last%2FJr/?',
                'https://shop.test/brands/Wilson/?person=First%20Last%2FJr'
            ],
            'display name differs from URL key' => [
                'https://shop.test/brands/index/index/brand/Wilson%20%26%20Sons/p/2/?p=1',
                'https://shop.test/brands/wilson-sons/?p=1',
                'brands',
                true,
                'Wilson & Sons',
                'wilson-sons'
            ],
            'empty query override' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/?price=&p=1',
                'https://shop.test/brands/Wilson/?price=&p=1'
            ],
            'plain brand' => [
                'https://shop.test/brands/index/index/brand/Wilson/',
                'https://shop.test/brands/Wilson/'
            ],
            'already canonical' => [
                'https://shop.test/brands/Wilson/?price=0-11',
                'https://shop.test/brands/Wilson/?price=0-11'
            ],
            'non-brand' => ['https://shop.test/catalog/?p=2', 'https://shop.test/catalog/?p=2'],
            'no current brand' => [
                'https://shop.test/brands/index/index/brand/Wilson/p/2/',
                'https://shop.test/brands/index/index/brand/Wilson/p/2/',
                'brands',
                false
            ],
            'overview with custom route' => [
                'https://shop.test/sub/en/brands/index/all/?p=2',
                'https://shop.test/sub/en/manufacturers/?p=2',
                'manufacturers'
            ]
        ];
    }
}
