<?php

namespace Helper;

use ArrayIterator;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Checkout\Model\Session;
use Magento\Directory\Model\ResourceModel\Country\Collection as CountryCollection;
use Magento\Directory\Model\ResourceModel\Region\Collection as RegionCollection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\HTTP\Header;
use Magento\Framework\Locale\Resolver;
use Magento\Framework\UrlInterface;
use Magento\Payment\Gateway\Data\AddressAdapterInterface;
use Magento\Payment\Gateway\Data\OrderAdapterInterface;
use Magento\Payment\Gateway\Data\PaymentDataObjectInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\Order\Payment;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Paynow\PaymentGateway\Gateway\Request\Payment\AuthorizeRequest;
use Paynow\PaymentGateway\Helper\ConfigHelper;
use Paynow\PaymentGateway\Helper\PaymentHelper;
use Paynow\PaymentGateway\Model\Logger\Logger;
use PHPUnit\Framework\TestCase;

class OrderItemsCategoryTest extends TestCase
{
    public function testCategoriesInOrderItemsAndAuthorizationPayload(): void
    {
        $store = $this->createStub(Store::class);
        $store->method('getRootCategoryId')->willReturn(2);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $config = $this->createStub(ConfigHelper::class);
        $config->method('isSendOrderItemsActive')->willReturn(true);
        $helper = $this->getMockBuilder(PaymentHelper::class)
            ->setConstructorArgs([
                $this->createStub(Context::class),
                $config,
                $this->createStub(ComponentRegistrarInterface::class),
                $storeManager,
                $this->createStub(ProductMetadataInterface::class),
                $this->createStub(ScopeConfigInterface::class),
                $this->createStub(UrlInterface::class),
                $this->createStub(File::class),
                $this->createStub(Resolver::class),
                $this->createStub(Logger::class)
            ])
            ->onlyMethods(['getContinueUrl', 'getStoreLocale'])
            ->getMock();
        $helper->expects(self::once())->method('getContinueUrl')->willReturn('https://example.com/return');
        $helper->expects(self::once())->method('getStoreLocale')->willReturn('en_US');

        $order = $this->createStub(OrderAdapterInterface::class);
        $order->method('getOrderIncrementId')->willReturn('000000001');
        $address = $this->createStub(AddressAdapterInterface::class);
        $order->method('getShippingAddress')->willReturn($address);
        $order->method('getBillingAddress')->willReturn($address);
        $payment = $this->createStub(PaymentDataObjectInterface::class);
        $payment->method('getOrder')->willReturn($order);
        $payment->method('getPayment')->willReturn($this->createStub(Payment::class));
        $regions = $this->createStub(RegionCollection::class);
        $regions->method('addRegionCodeFilter')->willReturnSelf();
        $regions->method('getFirstItem')->willReturn(new DataObject());
        $session = $this->createStub(Session::class);
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(123);
        $session->method('getQuote')->willReturn($quote);
        $builder = new AuthorizeRequest(
            $helper,
            $config,
            $regions,
            $this->createStub(CountryCollection::class),
            $session,
            $this->createStub(Header::class)
        );

        $cases = [
            'uncategorized' => [[], 'Other'],
            'root only' => [[2 => 'Root'], 'Other'],
            'blank names' => [[3 => '', 4 => '   ', 5 => null], 'Other'],
            'normal categories' => [[2 => 'Root', 3 => 'Shoes', 4 => 'Sale'], 'Shoes, Sale'],
            'mixed names' => [[3 => '', 4 => 'Shoes', 5 => '  '], 'Shoes'],
            'zero name' => [[3 => '0'], '0']
        ];
        $items = [];
        $expected = [];
        foreach ($cases as $label => [$names, $categoryName]) {
            $categories = [];
            foreach ($names as $id => $name) {
                $category = $this->createStub(Category::class);
                $category->method('getId')->willReturn($id);
                $category->method('getName')->willReturn($name);
                $categories[] = $category;
            }
            $collection = $this->createStub(Collection::class);
            $collection->method('addAttributeToSelect')->willReturnSelf();
            $collection->method('getIterator')->willReturn(new ArrayIterator($categories));
            $product = $this->createStub(Product::class);
            $product->method('getCategoryCollection')->willReturn($collection);
            $item = $this->createStub(Item::class);
            $item->method('getProduct')->willReturn($product);
            $item->method('getName')->willReturn($label);
            $item->method('getQtyOrdered')->willReturn(2);
            $item->method('getPrice')->willReturn(12.34);
            $items[] = $item;
            $expected[] = ['name' => $label, 'category' => $categoryName, 'quantity' => 2, 'price' => 1234];
        }
        $order->method('getItems')->willReturn($items);

        self::assertSame($expected, $helper->getOrderItems($order));
        self::assertSame($expected, $builder->build(['payment' => $payment])['body']['orderItems']);
    }
}
