<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
interface ADC_Module_Interface { public static function boot(): void; }
final class ADC_Settings { public static array $values=[]; public static function get(string $group,string $key,mixed $default=null): mixed { return self::$values[$key] ?? $default; } }
final class FakeAnalyticsDb
{
    public string $prefix='wp_'; public string $last=''; public array $prepared=[];
    public function prepare(string $sql,mixed ...$args): string { $this->last=$sql; $this->prepared[]=[$sql,$args]; return $sql; }
    public function get_results(string $sql,string $output): array { $this->last=$sql; return []; }
    public function get_row(string $sql,string $output): ?array { $this->last=$sql; return null; }
    public function query(string $sql): int|false { $this->last=$sql; return 1; }
    public function get_var(string $sql): mixed { $this->last=$sql; return null; }
}
$GLOBALS['wpdb']=new FakeAnalyticsDb();
define('ARRAY_A','ARRAY_A');
require_once __DIR__ . '/../../includes/analytics/class-adc-analytics-schema.php';
require_once __DIR__ . '/../../includes/analytics/class-adc-analytics-store.php';
require_once __DIR__ . '/../../includes/analytics/class-adc-analytics-retention.php';
require_once __DIR__ . '/../../includes/analytics/class-adc-analytics-settings.php';
function check(bool $condition,string $message): void { if(!$condition) { fwrite(STDERR,"FAIL: $message\n"); exit(1); } }
check(ADC_Analytics_Schema::table(ADC_Analytics_Schema::LEDGER)==='wp_adc_analytics_order_ledger','fixed-prefix table');
try { ADC_Analytics_Schema::table('not_a_table'); check(false,'table allowlist'); } catch (InvalidArgumentException) {}
check(!ADC_Analytics_Store::increment_traffic('2024-02-30',12,'direct','page',1),'invalid date rejected');
check(!ADC_Analytics_Store::increment_traffic('2024-02-29',24,'direct','page',1),'invalid hour rejected');
check(!ADC_Analytics_Store::increment_traffic('2024-02-29',12,'direct','https://x',1),'dimension allowlist');
check(ADC_Analytics_Store::increment_traffic('2024-02-29',12,'direct','page',1),'valid traffic increment');
check(str_contains($GLOBALS['wpdb']->last,'ON DUPLICATE KEY UPDATE views = views + VALUES(views)'),'atomic increment SQL');
check(!ADC_Analytics_Store::increment_campaign('2024-02-29','secret-source','paid','campaign'),'campaign remains inert');
check(!ADC_Analytics_Store::apply_commerce_metric('2024-02-29','usd','','orders_paid',0,1),'currency validation');
check(!ADC_Analytics_Store::apply_commerce_metric('2024-02-29','USD','','arbitrary',0,1),'metric allowlist');
check(ADC_Analytics_Store::apply_commerce_metric('2024-02-29','USD','','orders_paid',0,1),'valid commerce increment');
check(!ADC_Analytics_Store::claim_ledger(0,'order_paid','','USD',0,'2024-02-29','2024-02-29 00:00:00'),'invalid ledger ID');
ADC_Analytics_Store::delete_day('2024-02-29');
check(str_contains($GLOBALS['wpdb']->last,'DELETE FROM %i WHERE stat_date=%s'),'day deletion SQL bounded');
check(ADC_Analytics_Store::purge(ADC_Analytics_Schema::LEDGER,'2024-02-29')===0,'ledger cannot purge below commerce retention');
check(ADC_Analytics_Store::purge(ADC_Analytics_Schema::CAMPAIGNS,'2024-02-29')===1,'campaigns table key accepted for purge (B5)');
// Item 5: with shipped defaults the ledger must actually purge (default ledger >= default commerce).
$defaults=ADC_Analytics_Settings::defaults();
check($defaults['retention_ledger_days']>=$defaults['retention_commerce_days'],'default ledger retention is not shorter than commerce');
ADC_Settings::$values=[];
check(ADC_Analytics_Store::purge('ledger','2024-02-29')===1,'ledger purges with default retention settings');
check(str_contains($GLOBALS['wpdb']->last,'DELETE FROM %i WHERE stat_date < %s'),'ledger purge issues a bounded DELETE');
// Invariant: a stored ledger value below commerce is lifted by the helper, never purging earlier than commerce.
ADC_Settings::$values=['retention_commerce_days'=>400,'retention_ledger_days'=>100];
check(ADC_Analytics_Settings::retention_days('ledger')>=ADC_Analytics_Settings::retention_days('commerce'),'ledger never shorter than commerce via helper');
ADC_Settings::$values=[];
// Product reads are aggregated in SQL; the totals are never limited.
$db=$GLOBALS['wpdb'];
ADC_Analytics_Store::product_rows('2024-02-01','2024-02-29','USD',2);
check(str_contains($db->last,'GROUP BY product_id ORDER BY SUM(units) DESC, product_id ASC') && str_ends_with($db->last,' LIMIT %d'),'product list is grouped, ordered and limited');
check(end($db->prepared)[1]===[2],'product list limit value');
ADC_Analytics_Store::product_rows('2024-02-01','2024-02-29','USD',0);
check(!str_contains($db->last,'LIMIT'),'limit 0 reads every product');
ADC_Analytics_Store::product_rows('2024-02-01','2024-02-29','USD',5,7);
check(str_contains($db->last,'AND product_id = %d GROUP BY'),'product filter applies before grouping and limit');
check(ADC_Analytics_Store::product_units_total('2024-02-01','2024-02-29','USD')===0,'empty units total is zero');
check(str_contains($db->last,'SELECT SUM(units) FROM') && !str_contains($db->last,'LIMIT') && !str_contains($db->last,'GROUP BY'),'units total spans all products');
$totals=ADC_Analytics_Store::product_totals('2024-02-01','2024-02-29','USD');
check($totals['units']===0 && $totals['products']===0,'empty totals are zeroes');
check(str_contains($db->last,'COUNT(DISTINCT product_id)') && !str_contains($db->last,'LIMIT') && !str_contains($db->last,'GROUP BY'),'totals span all products');
check(ADC_Analytics_Store::product_rows('2024-02-01','2024-02-29','usd',2)===[] && ADC_Analytics_Store::product_rows('2024-02-01','2024-02-29','USD',101)===[],'product list validates input');
echo "storage-test: PASS\n";
