<?php

declare(strict_types=1);

namespace Osmium\Services\TradeOrdering\Models;

use Osmium\Core\Library\OsmiumPDO;
use Osmium\Core\Library\ServiceHooks;
use Osmium\Core\Library\ServiceLoader;
use Osmium\Core\Models\ServiceModel;

/**
 * Where the customer pages get their facts: who is logged in (Trade Accounts' trade.customer.current) and the shop's
 * products (shop.products.list, shop.product.get). Both come through hooks, so neither service's PHP is called.
 */
final class TradeOrderingSource
{
    /**
     * @return array{id: int, company_name: string, contact_name: string, status: string}|null null when nobody is logged in
     *
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function customer(object $osmium): ?array
    {
        $customer = self::hooks($osmium)->handle(event: 'trade.customer.current', payload: ['osmium' => $osmium]);

        if (!\is_array($customer)) return null;

        /** @var array{id: int, company_name: string, contact_name: string, status: string} $customer */
        return $customer;
    }

    /**
     * @return array<int, array<string, mixed>> every live product, as the shop describes it
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function products(object $osmium): array
    {
        $products = self::hooks($osmium)->handle(event: 'shop.products.list', payload: ['dataSource' => self::database($osmium), 'osmium' => $osmium]);

        if (!\is_array($products)) return [];

        $imagesPath = (string) ($osmium->config->site->imagesPath ?? '/assets/images');
        foreach ($products as &$product) {
            $product['image'] = self::bestImage($osmium, $imagesPath, $product);
        }

        return $products;
    }

    /**
     * The product's main image in the best format the site has (AVIF, then WebP, then jpg), as the shop's own pages show
     * it. A shop that gives only the finished jpg path keeps that jpg (or its better copies).
     *
     * @param array<string, mixed> $product
     * @param \Osmium\Core\Osmium $osmium
     */
    private static function bestImage(object $osmium, string $imagesPath, array $product): ?string
    {
        $image = $product['image'] ?? null;
        $partial = $product['imagePartial'] ?? null;
        if (\is_string($partial) && $partial !== '') {
            $best = $osmium->imagePath($partial);

            return $best !== '' ? $best : null;
        }

        $isUnder = $image !== null && \str_starts_with($image, $imagesPath . '/') && \str_ends_with($image, '.jpg');
        if (!$isUnder) return $image;

        $best = $osmium->imagePath(\substr($image, \strlen($imagesPath), -4));

        return $best !== '' ? $best : $image;
    }

    /**
     * @return array<int, array{id: int, parentId: ?int, name: string, path: string[], order: int[]}> the shop's category tree, in order
     *
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function categories(object $osmium): array
    {
        $categories = self::hooks($osmium)->handle(event: 'shop.categories', payload: ['dataSource' => self::database($osmium)]);

        return \is_array($categories) ? $categories : [];
    }

    /**
     * @return array<string, mixed>|null one product, as shop.product.get gives it
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function product(object $osmium, int $productId): ?array
    {
        $product = self::hooks($osmium)->handle(event: 'shop.product.get', payload: ['productId' => $productId, 'dataSource' => self::database($osmium)]);

        return \is_array($product) ? $product : null;
    }

    /**
     * @param int $productId 0 for every product
     * @return array<int, array<int, array<string, mixed>>> option types by product id, as shop.product.options gives them
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function options(object $osmium, int $productId = 0): array
    {
        $options = self::hooks($osmium)->handle(event: 'shop.product.options', payload: ['productId' => $productId, 'dataSource' => self::database($osmium)]);

        return \is_array($options) ? $options : [];
    }

    /**
     * @return string|null the address to put a product id after to open its documents (from Trade Downloads), or null when that service is not installed
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function documentsUrl(object $osmium): ?string
    {
        $url = self::hooks($osmium)->handle(event: 'trade.documents.url', payload: ['osmium' => $osmium]);

        return \is_string($url) ? $url : null;
    }

    /**
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function taxRatePercent(object $osmium): float
    {
        return (float) ($osmium->config->shop->taxRatePercent ?? 0);
    }

    /**
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function currencySign(object $osmium): string
    {
        return (string) ($osmium->config->shop->currencySign ?? '£');
    }

    /**
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function taxName(object $osmium): string
    {
        return (string) ($osmium->config->shop->taxName ?? 'VAT');
    }

    /**
     * @param \Osmium\Core\Osmium $osmium
     */
    private static function hooks(object $osmium): ServiceHooks
    {
        return new ServiceHooks(new ServiceLoader(new ServiceModel(self::database($osmium))));
    }

    /** @param \Osmium\Core\Osmium $osmium */
    private static function database(object $osmium): OsmiumPDO
    {
        return $osmium->dataSource ?? throw new \LogicException('The service needs a database connection');
    }
}
