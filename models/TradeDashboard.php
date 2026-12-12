<?php

declare(strict_types=1);

namespace Osmium\Services\TradeOrdering\Models;

use Osmium\Core\Library\OsmiumPDO;

/** Hook handler for dashboard.widgets: reads the basket and order numbers and hands them to the row. */
final class TradeDashboard
{
    /**
     * @param array{osmium: \Osmium\Core\Osmium, role?: string} $payload
     * @return array<string, mixed>
     */
    public static function widget(array $payload): array
    {
        $orders = new TradeOrder(self::database($payload['osmium']));

        return TradeDashboardCard::build(stats: $orders->dashboardStats(), viewFile: __DIR__ . '/../views/widgets/trade-stats.phtml');
    }

    /** @param \Osmium\Core\Osmium $osmium */
    private static function database(object $osmium): OsmiumPDO
    {
        return $osmium->dataSource ?? throw new \LogicException('The service needs a database connection');
    }
}
