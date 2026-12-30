<?php

namespace Tests\Integration;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\InventoryStock;
use App\Models\InventoryStockMovement;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseDocument;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

class WarehouseDocumentMySqlConcurrencyTest extends BaseTestCase
{
    private Business $business;

    private User $owner;

    private Unit $unit;

    private Warehouse $warehouse;

    private Product $product;

    /** @var list<int> */
    private array $fixtureDocumentIds = [];

    /** @var list<int> */
    private array $fixtureMovementIds = [];

    /** @var list<int> */
    private array $fixtureStockIds = [];

    public function createApplication()
    {
        $app = require Application::inferBasePath().'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL/InnoDB concurrency tests require DB_CONNECTION=mysql.');
        }

        $suffix = bin2hex(random_bytes(4));
        $this->business = Business::query()->create([
            'code' => 'mysql-concurrency-'.$suffix,
            'name' => 'MySQL Concurrency '.$suffix,
            'email' => 'mysql-concurrency-'.$suffix.'@test.local',
            'status' => 'active',
            'currency_code' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);
        $this->owner = User::query()->create([
            'name' => 'MySQL Concurrency Owner',
            'email' => 'mysql-concurrency-'.$suffix.'@test.local',
            'password' => 'password',
            'is_active' => true,
        ]);
        BusinessUser::query()->create([
            'business_id' => $this->business->id,
            'user_id' => $this->owner->id,
            'role' => 'owner',
            'status' => 'active',
            'is_owner' => true,
            'joined_at' => now(),
        ]);
        $this->unit = Unit::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Cai',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'business_id' => $this->business->id,
            'name' => 'MySQL Warehouse',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'business_id' => $this->business->id,
            'unit_id' => $this->unit->id,
            'sku' => 'MYSQL-CONCURRENCY-'.$suffix,
            'name' => 'MySQL Product',
            'product_type' => 'simple',
            'track_inventory' => true,
            'cost_price' => 100,
            'sale_price' => 100,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->business)) {
            $businessId = $this->business->id;
            $ownerId = $this->owner->id;
            DB::purge();
            DB::reconnect();
            DB::table('inventory_stock_movements')
                ->where('business_id', $businessId)
                ->whereIn('source_id', $this->fixtureDocumentIds)
                ->delete();
            DB::table('warehouse_document_details')->whereIn(
                'warehouse_document_id',
                $this->fixtureDocumentIds,
            )->delete();
            DB::table('warehouse_documents')->whereIn('id', $this->fixtureDocumentIds)->delete();
            DB::table('inventory_stocks')->whereIn('id', $this->fixtureStockIds)->delete();
            DB::table('products')->where('id', $this->product->id)->delete();
            DB::table('warehouses')->where('id', $this->warehouse->id)->delete();
            DB::table('units')->where('id', $this->unit->id)->delete();
            BusinessUser::query()->where('business_id', $businessId)->delete();
            User::query()->whereKey($ownerId)->delete();
            Business::withTrashed()->whereKey($businessId)->forceDelete();
        }

        parent::tearDown();
    }

    public function test_delete_and_confirm_serialize_on_document_lock(): void
    {
        $document = $this->createDraftDocument();
        $results = $this->runConcurrent($document->id, [
            'delete' => 'delete',
            'confirm' => 'confirm',
        ]);

        $this->assertCount(2, $results);
        $this->assertWorkersExitedCleanly($results);
        $payloads = collect($results)->pluck('payload');
        $this->assertSame(1, $payloads->where('result', 'success')->count());
        $this->assertSame(1, $payloads->whereIn('result', ['conflict', 'not_found'])->count());

        DB::purge();
        DB::reconnect();
        $fresh = WarehouseDocument::withTrashed()->findOrFail($document->id);
        $this->assertTrue(
            $fresh->trashed() || $fresh->status === WarehouseDocument::STATUS_CONFIRMED,
        );
        $this->assertSame(0, InventoryStockMovement::query()->where('business_id', $this->business->id)->count());
    }

    public function test_concurrent_cancel_creates_one_reversal_and_consistent_snapshot(): void
    {
        $document = $this->createCompletedDocument();
        $this->assertSame(1, InventoryStockMovement::query()
            ->where('source_type', InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT)
            ->where('source_id', $document->id)
            ->count());
        $results = $this->runConcurrent($document->id, [
            'cancel-a' => 'cancel',
            'cancel-b' => 'cancel',
        ]);

        $this->assertWorkersExitedCleanly($results);
        $payloads = collect($results)->pluck('payload');
        $this->assertSame(1, $payloads->where('result', 'success')->count());
        $this->assertSame(1, $payloads->where('result', 'conflict')->count());
        DB::purge();
        DB::reconnect();
        $this->assertDatabaseHas('warehouse_documents', [
            'id' => $document->id,
            'status' => WarehouseDocument::STATUS_CANCELLED,
        ]);
        $this->assertSame(1, InventoryStockMovement::query()
            ->where('source_type', InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT_REVERSAL)
            ->where('source_id', $document->id)
            ->count(), json_encode($results, JSON_THROW_ON_ERROR));

        $stock = InventoryStock::query()->where([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
        ])->firstOrFail();
        $this->assertEqualsWithDelta(0, (float) $stock->quantity_on_hand, 0.0001);
        $this->assertEqualsWithDelta(0, (float) $stock->inventory_value, 0.0001);
    }

    public function test_stale_worker_cannot_write_after_reclaim(): void
    {
        $document = $this->createPendingDocument();
        $directory = sys_get_temp_dir().'/gunners-concurrency-'.bin2hex(random_bytes(4));
        mkdir($directory);
        $release = $directory.'/release';
        $worker = $this->startWorker('claim-wait', $document->id, $directory);
        $this->waitForFile($directory.'/ready-claim-wait');
        $claim = json_decode(file_get_contents($directory.'/claim.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertNotNull($claim['token'], json_encode($claim, JSON_THROW_ON_ERROR));

        DB::purge();
        DB::reconnect();
        $updated = DB::table('warehouse_documents')->where('id', $document->id)->update([
            'inventory_processing_started_at' => DB::raw('DATE_SUB(NOW(), INTERVAL 30 MINUTE)'),
        ]);
        $this->assertSame(1, $updated);
        $this->assertSame(
            'processing',
            DB::table('warehouse_documents')->where('id', $document->id)->value('inventory_status'),
        );
        $newToken = app(\App\Repositories\WarehouseDocumentRepository::class)
            ->claimInventoryProcessing($document->id);
        $this->assertNotNull($newToken, json_encode([
            'document' => DB::table('warehouse_documents')->where('id', $document->id)->first(),
            'claim' => $claim,
        ], JSON_THROW_ON_ERROR));
        touch($release);
        $result = $this->finishWorker($worker);
        $this->assertSame(0, $result['exit_code'], json_encode($result));
        $this->assertSame('fenced', $result['payload']['lease_result']);
        DB::purge();
        DB::reconnect();
        $this->assertDatabaseHas('warehouse_documents', [
            'id' => $document->id,
            'inventory_status' => 'processing',
            'inventory_processing_token' => $newToken,
        ]);
        $this->removeDirectory($directory);
    }

    private function createDraftDocument(): WarehouseDocument
    {
        $document = WarehouseDocument::query()->create([
            'business_id' => $this->business->id,
            'document_type' => WarehouseDocument::TYPE_IMPORT,
            'warehouse_id' => $this->warehouse->id,
            'document_date' => now()->toDateString(),
            'status' => WarehouseDocument::STATUS_DRAFT,
            'subtotal_amount' => 100,
            'tax_amount' => 0,
            'total_amount' => 100,
            'created_by' => $this->owner->id,
        ]);
        $this->fixtureDocumentIds[] = $document->id;
        $document->details()->create($this->detailAttributes($document->id));

        return $document;
    }

    private function createPendingDocument(): WarehouseDocument
    {
        $document = $this->createDraftDocument();
        DB::table('warehouse_documents')->where('id', $document->id)->update([
            'status' => WarehouseDocument::STATUS_CONFIRMED,
            'inventory_status' => 'pending',
        ]);

        return $document->fresh();
    }

    private function createCompletedDocument(): WarehouseDocument
    {
        $document = $this->createPendingDocument();
        $stock = InventoryStock::query()->create([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity_on_hand' => 1,
            'avg_unit_cost' => 100,
            'inventory_value' => 100,
        ]);
        $this->fixtureStockIds[] = $stock->id;
        $movement = InventoryStockMovement::query()->create([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'unit_id' => $this->unit->id,
            'source_type' => InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT,
            'source_id' => $document->id,
            'source_line_id' => $document->details()->firstOrFail()->id,
            'movement_type' => InventoryStockMovement::TYPE_IMPORT,
            'movement_date' => now()->toDateString(),
            'posted_at' => now(),
            'quantity_delta' => 1,
            'unit_cost' => 100,
            'value_delta' => 100,
            'created_by' => $this->owner->id,
        ]);
        $this->fixtureMovementIds[] = $movement->id;
        DB::table('warehouse_documents')->where('id', $document->id)->update([
            'inventory_status' => 'completed',
        ]);

        return $document->fresh();
    }

    private function detailAttributes(int $documentId): array
    {
        return [
            'warehouse_document_id' => $documentId,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'quantity' => 1,
            'unit_price' => 100,
            'subtotal' => 100,
            'tax_rate' => 0,
            'tax_price' => 0,
            'total_price' => 100,
        ];
    }

    /**
     * @param  array<string, string>  $operations
     * @return array<int, array{operation: string, result: string, exception_class?: string, exception_message?: string}>
     */
    private function runConcurrent(int $documentId, array $operations): array
    {
        $directory = sys_get_temp_dir().'/gunners-concurrency-'.bin2hex(random_bytes(4));
        mkdir($directory);
        $workers = [];

        foreach ($operations as $name => $operation) {
            $workers[$name] = $this->startWorker($operation, $documentId, $directory, $name);
        }

        foreach (array_keys($operations) as $name) {
            $this->waitForFile($directory.'/ready-'.$name);
        }
        touch($directory.'/release');

        $results = array_map(fn (array $worker): array => $this->finishWorker($worker), $workers);

        $this->removeDirectory($directory);

        return $results;
    }

    /**
     * @return array{process: resource, pipes: array<int, resource>, operation: string}
     */
    private function startWorker(string $operation, int $documentId, string $directory, ?string $workerLabel = null): array
    {
        $command = [
            PHP_BINARY,
            base_path('tests/Integration/WarehouseDocumentMySqlConcurrencyWorker.php'),
            $operation,
            (string) $documentId,
            (string) $this->business->id,
            (string) $this->owner->id,
            $directory,
            $workerLabel ?? $operation,
        ];
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, base_path());
        $this->assertIsResource($process);

        return compact('process', 'pipes', 'operation');
    }

    /**
     * @param  array{process: resource, pipes: array<int, resource>, operation: string}  $worker
     * @return array{exit_code: int, payload: array<string, mixed>, stderr: string}
     */
    private function finishWorker(array $worker): array
    {
        fclose($worker['pipes'][0]);
        $stdout = stream_get_contents($worker['pipes'][1]);
        $stderr = stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]);
        fclose($worker['pipes'][2]);
        $exitCode = proc_close($worker['process']);
        $payload = json_decode(trim($stdout), true);

        return [
            'exit_code' => $exitCode,
            'payload' => is_array($payload) ? $payload : [
                'operation' => $worker['operation'],
                'result' => 'invalid_output',
            ],
            'stderr' => $stderr,
        ];
    }

    /**
     * @param  array<int, array{exit_code: int, payload: array<string, mixed>, stderr: string}>  $results
     */
    private function assertWorkersExitedCleanly(array $results): void
    {
        foreach ($results as $result) {
            $this->assertSame(
                $result['payload']['expected_exit_code'] ?? 0,
                $result['exit_code'],
                json_encode($result, JSON_THROW_ON_ERROR),
            );
            $this->assertNotSame('exception', $result['payload']['result'] ?? null, json_encode($result, JSON_THROW_ON_ERROR));
        }
    }

    private function waitForFile(string $path): void
    {
        $deadline = microtime(true) + 5;
        while (! file_exists($path) && microtime(true) < $deadline) {
            usleep(10000);
        }
        $this->assertFileExists($path);
    }

    private function removeDirectory(string $directory): void
    {
        foreach (glob($directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
}
