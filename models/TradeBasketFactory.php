<?php

declare(strict_types=1);

namespace Osmium\Services\TradeOrdering\Models;

use Osmium\Core\Library\OsmiumPDO;

/** Puts together a TradeBasket wired to the real shop, customer terms, excluded brands, tax rate and confirmation email. */
final class TradeBasketFactory
{
    /**
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function make(object $osmium): TradeBasket
    {
        $db = self::database($osmium);

        return new TradeBasket(
            orders: new TradeOrder($db),
            items: new TradeOrderItem($db),
            product: static fn(int $id): ?array => TradeOrderingSource::product($osmium, $id),
            options: static fn(int $id): array => TradeOrderingSource::options($osmium, $id)[$id] ?? [],
            discountOptions: static fn(): bool => TradeOrderingConfig::get()['discountOptions'],
            terms: static fn(int $customerId): array => self::terms($db, $customerId),
            excludedBrandIds: static fn(): array => (new TradeBrandExclusions($db))->ids(),
            taxRatePercent: static fn(): float => TradeOrderingSource::taxRatePercent($osmium),
            afterSubmit: static fn(int $orderId): bool => (new TradeOrderMailer($osmium))->sendConfirmation($orderId),
        );
    }

    /**
     * @param \Osmium\Core\Library\OsmiumPDO $db
     * @return array{discount_percent: float, payment_terms: ?string} a customer with no terms gets no discount and no stated terms
     */
    public static function terms(object $db, int $customerId): array
    {
        $row = null;
        foreach ((new TradeCustomerTerms($db))->getMany([$customerId]) as $candidate) {
            if ((int) $candidate['customer_id'] === $customerId) $row = $candidate;
        }

        return [
            'discount_percent' => $row === null ? 0.0 : (float) $row['discount_percent'],
            'payment_terms' => $row === null || ($row['payment_terms'] ?? '') === '' ? null : (string) $row['payment_terms'],
        ];
    }

    /** @param \Osmium\Core\Osmium $osmium */
    private static function database(object $osmium): OsmiumPDO
    {
        return $osmium->dataSource ?? throw new \LogicException('The service needs a database connection');
    }
}
