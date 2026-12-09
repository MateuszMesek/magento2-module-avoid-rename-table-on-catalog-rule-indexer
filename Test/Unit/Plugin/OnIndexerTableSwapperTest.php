<?php
declare(strict_types=1);

namespace MateuszMesek\AvoidRenameTableOnCatalogRuleIndexer\Test\Unit\Plugin;

use Magento\CatalogRule\Model\Indexer\IndexerTableSwapper;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use MateuszMesek\AvoidRenameTable\Api\ReplicaTransferInterface;
use MateuszMesek\AvoidRenameTableOnCatalogRuleIndexer\Plugin\OnIndexerTableSwapper;
use PHPUnit\Framework\TestCase;

class OnIndexerTableSwapperTest extends TestCase
{
    /**
     * @var string[]|null
     */
    private ?array $swapped = null;

    /**
     * @var string[]
     */
    private array $truncated = [];

    public function testTablesLeftByTheTransferAreSwapped(): void
    {
        $this->swapTables(['catalogrule_product', 'catalogrule_product_price'], ['catalogrule_product']);

        $this->assertSame(['catalogrule_product'], $this->swapped);
    }

    public function testTransferredWorkingTableIsEmptiedForTheNextReindex(): void
    {
        $this->swapTables(['catalogrule_product', 'catalogrule_product_price'], ['catalogrule_product']);

        $this->assertSame(['catalogrule_product_price__temp'], $this->truncated);
    }

    public function testNothingIsSwappedWhenEveryTableIsTransferred(): void
    {
        $this->swapTables(['catalogrule_product_price'], []);

        $this->assertNull($this->swapped);
        $this->assertSame(['catalogrule_product_price__temp'], $this->truncated);
    }

    public function testNothingIsEmptiedWhenNoTableIsTransferred(): void
    {
        $this->swapTables(['catalogrule_product'], ['catalogrule_product']);

        $this->assertSame([], $this->truncated);
        $this->assertSame(['catalogrule_product'], $this->swapped);
    }

    /**
     * Swap the tables while the replica transfer leaves the given ones for the native swap
     *
     * @param string[] $tableNames
     * @param string[] $tablesToSwap
     * @return void
     */
    private function swapTables(array $tableNames, array $tablesToSwap): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('truncateTable')->willReturnCallback(function (string $table) use ($connection) {
            $this->truncated[] = $table;

            return $connection;
        });

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);

        $subject = $this->createMock(IndexerTableSwapper::class);
        $subject->method('getWorkingTableName')
            ->willReturnCallback(static fn (string $table): string => $table . '__temp');

        $replicaTransfer = $this->createMock(ReplicaTransferInterface::class);
        $replicaTransfer->expects($this->once())
            ->method('execute')
            ->with(
                $connection,
                $tableNames,
                $this->callback(
                    static fn (callable $getReplicaName): bool => $getReplicaName('catalogrule_product')
                        === 'catalogrule_product__temp'
                )
            )
            ->willReturn($tablesToSwap);

        $proceed = function (array $tables): void {
            $this->swapped = $tables;
        };

        (new OnIndexerTableSwapper($resourceConnection, $replicaTransfer))
            ->aroundSwapIndexTables($subject, $proceed, $tableNames);
    }
}
