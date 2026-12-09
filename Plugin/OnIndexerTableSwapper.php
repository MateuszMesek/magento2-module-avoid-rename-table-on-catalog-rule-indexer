<?php
declare(strict_types=1);

namespace MateuszMesek\AvoidRenameTableOnCatalogRuleIndexer\Plugin;

use Magento\CatalogRule\Model\Indexer\IndexerTableSwapper;
use Magento\Framework\App\ResourceConnection;
use MateuszMesek\AvoidRenameTable\Api\ReplicaTransferInterface;

/**
 * Transfers the working table's data into the tables the policy picks; swaps the others as Magento does
 */
class OnIndexerTableSwapper
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param ReplicaTransferInterface $replicaTransfer
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly ReplicaTransferInterface $replicaTransfer
    ) {
    }

    /**
     * Swap the tables: transfer or swap, table by table
     *
     * The swapper keeps a transferred working table until it is destroyed and hands it out again,
     * so it is emptied for the next full reindex of a long-running process.
     *
     * @param IndexerTableSwapper $subject
     * @param callable $proceed
     * @param array $originalTablesNames
     * @return void
     */
    public function aroundSwapIndexTables(
        IndexerTableSwapper $subject,
        callable $proceed,
        array $originalTablesNames
    ): void {
        $connection = $this->resourceConnection->getConnection();
        $tablesToSwap = $this->replicaTransfer->execute(
            $connection,
            $originalTablesNames,
            [$subject, 'getWorkingTableName']
        );

        foreach (array_diff($originalTablesNames, $tablesToSwap) as $transferredTableName) {
            $connection->truncateTable($subject->getWorkingTableName($transferredTableName));
        }

        if (!$tablesToSwap) {
            return;
        }

        $proceed($tablesToSwap);
    }
}
