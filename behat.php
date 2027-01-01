<?php

declare(strict_types=1);

use App\Tests\Application\AddItemContext;
use App\Tests\Application\CategoriesContext;
use App\Tests\Application\DeleteItemContext;
use App\Tests\Application\EntriesContext;
use App\Tests\Application\InventoryContext;
use App\Tests\Application\ItemStatusContext;
use App\Tests\Application\KitPhotosContext;
use App\Tests\Application\KitsContext;
use App\Tests\Application\KitsOnSiteContext;
use App\Tests\Application\OrderAlertsContext;
use App\Tests\Application\OrderMailsContext;
use App\Tests\Application\OrdersContext;
use App\Tests\Application\PurchasesContext;
use App\Tests\Application\ReadingContext;
use App\Tests\Application\RemindersContext;
use App\Tests\Application\SitePhotoContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/, in the business's words, run through the use
// cases on the application's own container with the in-memory adapters (TestContainer, made anew
// for each scenario). Behat gives each context, and each step, the services they name by type
// (`autowire`). Every context is listed here: the shared one first, then one per part. The ways in
// are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            InventoryContext::class,
            AddItemContext::class,
            ItemStatusContext::class,
            PurchasesContext::class,
            EntriesContext::class,
            CategoriesContext::class,
            RemindersContext::class,
            ReadingContext::class,
            DeleteItemContext::class,
            OrderMailsContext::class,
            OrdersContext::class,
            OrderAlertsContext::class,
            KitsContext::class,
            KitPhotosContext::class,
            KitsOnSiteContext::class,
            SitePhotoContext::class,
        ),
    ),
);
