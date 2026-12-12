<?php

declare(strict_types=1);

namespace Osmium\Services\TradeOrdering\Models;

use Osmium\Core\Library\OsmiumPDO;

/** Builds and sends an order's PDF (acknowledgement, confirmation or invoice by status). Used by the admin and by the customer's own download. */
final class TradeOrderDocument
{
    /** @param array<string, mixed> $order the order with the customer's details joined on (getForAdmin) */
    public static function hasDocument(array $order): bool
    {
        return TradeInvoiceLayout::document((string) $order['status']) !== null;
    }

    /**
     * Streams the PDF and ends the request. @param array<string, mixed> $order
     *
     * @param array<string, mixed> $order
     * @param \Osmium\Core\Osmium $osmium
     */
    public static function send(object $osmium, array $order): never
    {
        $document = TradeInvoiceLayout::document((string) $order['status']) ?? throw new \LogicException('There is no invoice layout for this order status');
        $config = $osmium->config;
        $taxName = (string) ($config->shop->taxName ?? 'VAT');
        $items = (new TradeOrderItem(self::database($osmium)))->listByOrder((int) $order['id']);
        $pdf = (new TradeInvoicePdf())->build(
            order: $order,
            items: $items,
            companyLines: TradeInvoiceLayout::companyLines(company: $osmium->company(), taxName: $taxName),
            siteName: (string) ($config->site->name ?? ''),
            sign: (string) ($config->shop->currencySign ?? '£'),
            taxName: $taxName,
        );

        $filename = TradeInvoiceLayout::filename(prefix: $document['prefix'], reference: (string) $order['reference']);
        \header('Content-Type: application/pdf');
        \header('Content-Disposition: attachment; filename="' . $filename . '"');
        \header('Content-Length: ' . \strlen($pdf));
        \header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdf;
        exit;
    }

    /** @param \Osmium\Core\Osmium $osmium */
    private static function database(object $osmium): OsmiumPDO
    {
        return $osmium->dataSource ?? throw new \LogicException('The service needs a database connection');
    }
}
