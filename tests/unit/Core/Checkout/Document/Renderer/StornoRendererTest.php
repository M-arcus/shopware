<?php declare(strict_types=1);

namespace Shopware\Tests\Unit\Core\Checkout\Document\Renderer;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\IntraCommunityTaxResolver;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Document\DocumentException;
use Shopware\Core\Checkout\Document\Renderer\DocumentRendererConfig;
use Shopware\Core\Checkout\Document\Renderer\StornoRenderer;
use Shopware\Core\Checkout\Document\Service\DocumentConfigLoader;
use Shopware\Core\Checkout\Document\Service\DocumentFileRendererRegistry;
use Shopware\Core\Checkout\Document\Struct\DocumentGenerateOperation;
use Shopware\Core\Checkout\DocumentV2\Service\ReferenceInvoiceLoader;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Log\Package;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\Language\LanguageEntity;
use Shopware\Core\System\Locale\LocaleEntity;
use Shopware\Core\System\NumberRange\ValueGenerator\NumberRangeValueGeneratorInterface;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticEntityRepository;
use Shopware\Core\Test\Stub\Doctrine\FakeQueryBuilder;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @internal
 */
#[Package('after-sales')]
#[CoversClass(StornoRenderer::class)]
class StornoRendererTest extends TestCase
{
    private const ORDER_ID = '0192b305fddb7347be83a311a82f0649';

    /**
     * @var list<string>|null
     */
    private ?array $orderSearchLanguageIdChain = null;

    public function testRenderLoadsTheOrderInItsOwnLanguage(): void
    {
        $context = Context::createDefaultContext();
        $context->assign(['languageIdChain' => [Uuid::randomHex(), Defaults::LANGUAGE_SYSTEM]]);

        $renderer = $this->createRenderer([
            ['language_id' => Defaults::LANGUAGE_SYSTEM, 'parent_id' => null, 'ids' => self::ORDER_ID],
        ]);

        $renderer->render([self::ORDER_ID => new DocumentGenerateOperation(self::ORDER_ID)], $context, new DocumentRendererConfig());

        static::assertSame([Defaults::LANGUAGE_SYSTEM], $this->orderSearchLanguageIdChain);
    }

    public function testRenderReportsTheOrderAsNotFoundWhenTheInvoicedOrderVersionHasNoLanguage(): void
    {
        $renderer = $this->createRenderer(orderLanguages: []);

        $result = $renderer->render(
            [self::ORDER_ID => new DocumentGenerateOperation(self::ORDER_ID)],
            Context::createDefaultContext(),
            new DocumentRendererConfig()
        );

        $error = $result->getOrderError(self::ORDER_ID);
        static::assertInstanceOf(DocumentException::class, $error);
        static::assertSame(DocumentException::orderNotFound(self::ORDER_ID)->getMessage(), $error->getMessage());
    }

    public function testRenderNegatesAllOrderTotals(): void
    {
        $order = new OrderEntity();
        $order->setId(self::ORDER_ID);
        $order->setSalesChannelId(Uuid::randomHex());

        $locale = new LocaleEntity();
        $locale->setCode('en-GB');
        $language = new LanguageEntity();
        $language->setId(Defaults::LANGUAGE_SYSTEM);
        $language->setLocale($locale);
        $order->setLanguage($language);
        $order->setLanguageId(Defaults::LANGUAGE_SYSTEM);
        $order->setPrice(new CartPrice(
            84.03,
            100.0,
            99.98,
            new CalculatedTaxCollection(),
            new TaxRuleCollection(),
            CartPrice::TAX_STATE_GROSS,
            99.98
        ));
        $order->setAmountTotal(100.0);
        $order->setAmountNet(84.03);
        $order->setShippingTotal(0.0);

        $renderer = $this->createRenderer([
            ['language_id' => Defaults::LANGUAGE_SYSTEM, 'parent_id' => null, 'ids' => self::ORDER_ID],
        ], $order);

        $result = $renderer->render(
            [self::ORDER_ID => new DocumentGenerateOperation(self::ORDER_ID)],
            Context::createDefaultContext(),
            new DocumentRendererConfig()
        );

        static::assertCount(0, $result->getErrors());
        $renderedOrder = $result->getSuccess()[self::ORDER_ID]->getOrder();
        static::assertInstanceOf(OrderEntity::class, $renderedOrder);

        static::assertSame(-100.0, $renderedOrder->getAmountTotal());
        static::assertSame(-84.03, $renderedOrder->getAmountNet());
        static::assertSame(-100.0, $renderedOrder->getPrice()->getTotalPrice());
        static::assertSame(-99.98, $renderedOrder->getPrice()->getRawTotal());
    }

    /**
     * @param list<array<string, string|null>> $orderLanguages rows of the order language query
     */
    private function createRenderer(array $orderLanguages, ?OrderEntity $order = null): StornoRenderer
    {
        if ($order === null) {
            $order = new OrderEntity();
            $order->setId(self::ORDER_ID);
        }

        $orderRepository = StaticEntityRepository::of(OrderCollection::class, [
            function (Criteria $criteria, Context $context) use ($order): OrderCollection {
                $this->orderSearchLanguageIdChain = $context->getLanguageIdChain();

                return new OrderCollection([$order]);
            },
        ]);

        $referenceInvoiceLoaderConnection = static::createStub(Connection::class);
        $referenceInvoiceLoaderConnection->method('createQueryBuilder')->willReturn(new FakeQueryBuilder(
            $referenceInvoiceLoaderConnection,
            [[
                'id' => Uuid::randomHex(),
                'orderId' => self::ORDER_ID,
                'orderVersionId' => Defaults::LIVE_VERSION,
                'versionId' => Defaults::LIVE_VERSION,
                'deepLinkCode' => '',
                'config' => '{"documentNumber":"1000"}',
                'documentNumber' => '1000',
            ]],
        ));

        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn($orderLanguages);

        return new StornoRenderer(
            $orderRepository,
            new DocumentConfigLoader(static::createStub(EntityRepository::class), static::createStub(EntityRepository::class)),
            static::createStub(EventDispatcherInterface::class),
            static::createStub(NumberRangeValueGeneratorInterface::class),
            new ReferenceInvoiceLoader($referenceInvoiceLoaderConnection),
            $connection,
            static::createStub(DocumentFileRendererRegistry::class),
            new NativeClock(),
            static::createStub(IntraCommunityTaxResolver::class),
        );
    }
}
