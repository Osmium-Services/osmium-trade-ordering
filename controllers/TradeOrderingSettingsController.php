<?php

declare(strict_types=1);

namespace Osmium\Services\TradeOrdering\Controllers;

use Osmium\Core\Library\OsmiumPDO;
use Osmium\Core\Library\ServiceHooks;
use Osmium\Core\Library\ServiceLoader;
use Osmium\Core\Models\ServiceModel;
use Osmium\Modules\Admin\Core\AdminController;
use Osmium\Services\TradeOrdering\Models\TradeBrandExclusions;
use Osmium\Services\TradeOrdering\Models\TradeBrandRules;
use Osmium\Services\TradeOrdering\Models\TradeCategoryModes;
use Osmium\Services\TradeOrdering\Models\TradeCategoryRules;
use Osmium\Services\TradeOrdering\Models\TradeOrderingConfig;

/**
 * Trade Ordering settings: which shop brands get the trade discount, and how each shop category appears on the price list. A full-page form POST/redirect flow.
 *
 * Routes:
 *   - index() → /admin/settings/trade-ordering/  (GET shows the page; POST saves)
 */
class TradeOrderingSettingsController extends AdminController
{
    private const FLASH_KEYS = ['trade_ordering_saved', 'trade_ordering_error'];

    public function index(): void
    {
        $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($isPost) $this->save();

        $brands = $this->shopBrands();
        $exclusions = new TradeBrandExclusions($this->database());

        $this->data['admin']['shopBrandsAvailable'] = $brands !== null;
        $this->data['admin']['brandRows'] = TradeBrandRules::rows(brands: $brands ?? [], excludedIds: $exclusions->ids());
        $categories = $this->shopCategories();
        $config = TradeOrderingConfig::get();
        $this->data['admin']['discountOptions'] = $config['discountOptions'];
        $this->data['admin']['sendEmails'] = $config['sendEmails'];
        $this->data['admin']['shopCategoriesAvailable'] = $categories !== null;
        $this->data['admin']['categoryRows'] = TradeCategoryModes::rows(categories: $categories ?? [], modes: (new TradeCategoryRules($this->database()))->modes());
        $this->data['admin']['categoryLabels'] = TradeCategoryModes::LABELS;
        $this->data['admin']['settingsSaved'] = $_SESSION['trade_ordering_saved'] ?? false;
        $this->data['admin']['settingsError'] = $_SESSION['trade_ordering_error'] ?? false;
        foreach (self::FLASH_KEYS as $key) {
            unset($_SESSION[$key]);
        }

        $this->setView('trade-ordering-settings/index.phtml');
    }

    private function save(): void
    {
        $csrfValid = $this->admin->auth->validateCsrf();
        if (!$csrfValid) $this->fail('Invalid form submission. Please try again.');

        $brands = $this->shopBrands();
        $noBrands = $brands === null;
        if ($noBrands) {
            $this->fail('The shop did not answer, so the brands could not be saved. Check the shop is installed and up to date.');

            return;
        }

        $exclusions = new TradeBrandExclusions($this->database());
        $ticked = \array_map('intval', (array) ($_POST['eligible'] ?? []));
        $exclusions->replace(TradeBrandRules::nextExclusions(brands: $brands, currentExcluded: $exclusions->ids(), tickedIds: $ticked));

        TradeOrderingConfig::save(discountOptions: isset($_POST['discount_options']), sendEmails: isset($_POST['send_emails']));

        $categories = $this->shopCategories();
        $hasCategories = $categories !== null;
        if ($hasCategories) {
            $rules = new TradeCategoryRules($this->database());
            $rules->replace(TradeCategoryModes::next(categories: $categories, current: $rules->modes(), posted: (array) ($_POST['category_mode'] ?? [])));
        }

        $this->admin->model->changelog->log(description: 'Updated Trade Ordering settings (brand discount, option prices, order emails and price list categories)', recordType: 'settings');

        $_SESSION['trade_ordering_saved'] = true;
        $this->redirect('settings/trade-ordering/');
    }

    /** @return array<int, array{id: int, name: string}>|null null when the shop did not answer */
    private function shopBrands(): ?array
    {
        $hooks = new ServiceHooks(new ServiceLoader(new ServiceModel($this->database())));

        return $hooks->handle('shop.brands', ['dataSource' => $this->database()]);
    }

    /** @return array<int, array{id: int, parentId: ?int, name: string, path: string[], order: int[]}>|null null when the shop did not answer */
    private function shopCategories(): ?array
    {
        $hooks = new ServiceHooks(new ServiceLoader(new ServiceModel($this->database())));

        return $hooks->handle('shop.categories', ['dataSource' => $this->database()]);
    }

    private function fail(string $message): void
    {
        $_SESSION['trade_ordering_error'] = $message;
        $this->redirect('settings/trade-ordering/');
    }

    private function database(): OsmiumPDO
    {
        return $this->osmium->dataSource ?? throw new \LogicException('The service needs a database connection');
    }
}
