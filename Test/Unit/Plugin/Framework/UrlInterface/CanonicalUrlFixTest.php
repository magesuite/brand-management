<?php

declare(strict_types=1);

namespace MageSuite\BrandManagement\Test\Unit\Plugin\Framework\UrlInterface;

class CanonicalUrlFixTest extends \PHPUnit\Framework\TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('getUrls')]
    public function testItRewritesUrlToCanonicalBrandUrl(string $url, string $expectedUrl, array $context = []): void
    {
        $brandData = array_key_exists('brand', $context) ? $context['brand'] : ['brand_name' => 'Wilson', 'brand_url_key' => 'Wilson'];
        $configuration = $this->createStub(\MageSuite\BrandManagement\Helper\Configuration::class);
        $configuration->method('getRouteToBrand')->willReturn($context['route'] ?? 'brands');
        $registry = $this->createStub(\Magento\Framework\Registry::class);
        $registry->method('registry')->willReturn($brandData === null ? null : new \Magento\Framework\DataObject($brandData));
        $parametersFactory = $this->createStub(\Laminas\Stdlib\ParametersFactory::class);
        $parametersFactory->method('create')->willReturnCallback(fn(): \Laminas\Stdlib\Parameters => new \Laminas\Stdlib\Parameters());
        $plugin = new \MageSuite\BrandManagement\Plugin\Framework\UrlInterface\CanonicalUrlFix($configuration, $registry, $parametersFactory);
        $subject = $this->createStub(\Magento\Framework\UrlInterface::class);

        $this->assertSame($expectedUrl, $plugin->afterGetUrl($subject, $url, '*/*/*', $context['route_params'] ?? []));
    }

    public static function getUrls(): array
    {
        return [
            'sorting changed twice keeps only the current sorting' => [
                'https://shop.test/brands/index/index/brand/Wilson/product_list_order/name/product_list_dir/asc/?product_list_order=price&product_list_dir=desc',
                'https://shop.test/brands/Wilson/?product_list_order=price&product_list_dir=desc'
            ],
            'escaped sorting keeps escaped separators' => [
                'https://shop.test/brands/index/index/brand/Wilson/product_list_order/name/product_list_dir/asc/?product_list_order=price&amp;product_list_dir=desc',
                'https://shop.test/brands/Wilson/?product_list_order=price&amp;product_list_dir=desc',
                ['route_params' => ['_escape' => true]]
            ],
            'stacked filters move into the query' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/?person=Firstname+Lastname&price=0-11',
                'https://shop.test/brands/Wilson/?price=0-11&person=Firstname%20Lastname'
            ],
            'removed filter is dropped and other filters stay' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/person/First%20Last/?p=1',
                'https://shop.test/brands/Wilson/?person=First%20Last&amp;p=1',
                ['route_params' => ['_query' => ['price' => null], '_escape' => true]]
            ],
            'clear all drops every removed filter' => [
                'https://shop.test/brands/index/index/brand/Wilson/price/0-11/person/First%20Last/?product_list_order=price',
                'https://shop.test/brands/Wilson/?product_list_order=price',
                ['route_params' => ['_query' => ['price' => null, 'person' => null]]]
            ],
            'custom route keeps store base path and fragment' => [
                'https://shop.test/sub/en/brands/index/index/brand/Wilson/price/0-11/p/2/?p=3&product_list_limit=24#products',
                'https://shop.test/sub/en/manufacturers/Wilson/?price=0-11&p=3&product_list_limit=24#products',
                ['route' => 'manufacturers']
            ],
            'encoded route value is decoded once' => [
                'https://shop.test/brands/index/index/brand/Wilson/person/First%20Last%2FJr/?',
                'https://shop.test/brands/Wilson/?person=First%20Last%2FJr'
            ],
            'brand name differing from url key' => [
                'https://shop.test/brands/index/index/brand/Wilson%20%26%20Sons/p/2/?p=1',
                'https://shop.test/brands/wilson-sons/?p=1',
                ['brand' => ['brand_name' => 'Wilson & Sons', 'brand_url_key' => 'wilson-sons']]
            ],
            'brand without parameters' => [
                'https://shop.test/brands/index/index/brand/Wilson/',
                'https://shop.test/brands/Wilson/'
            ],
            'url without current brand stays unchanged' => [
                'https://shop.test/brands/index/index/brand/Wilson/p/2/',
                'https://shop.test/brands/index/index/brand/Wilson/p/2/',
                ['brand' => null]
            ],
            'overview page uses configured route' => [
                'https://shop.test/sub/en/brands/index/all/?p=2',
                'https://shop.test/sub/en/manufacturers/?p=2',
                ['route' => 'manufacturers']
            ]
        ];
    }
}
