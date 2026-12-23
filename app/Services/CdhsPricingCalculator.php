<?php

namespace App\Services;

class CdhsPricingCalculator
{
    public function setup(?int $year = null): array
    {
        $catalog = config('environment_permit_catalog');
        $rates = config('cdhs_pricing.net_monthly_minimum_wage_by_year', []);
        $year ??= (int) now()->format('Y');
        $mapTopics = static fn (array $topics): array => array_values(array_map(static function (array $topic): array {
            $fees = [];
            foreach ($topic['fees'] ?? [] as $scope => $fee) {
                $fees[$scope] = ['net' => (float) ($fee['net'] ?? 0)];
            }

            return ['key' => $topic['key'], 'label' => $topic['label'], 'fees' => $fees];
        }, $topics));

        return [
            'year' => $year,
            'net_monthly_minimum_wage' => isset($rates[$year]) ? (float) $rates[$year] : null,
            'base_percentages' => config('cdhs_pricing.base_percentages'),
            'topic_fee_percent' => (float) config('cdhs_pricing.topic_fee_percent'),
            'fee_catalog_year' => (int) ($catalog['year'] ?? 0),
            'permits' => $mapTopics($catalog['permits'] ?? []),
            'licenses' => $mapTopics($catalog['licenses'] ?? []),
        ];
    }

    public function calculate(string $scope, array $permitTopicKeys, array $licenseTopicKeys, ?int $year = null): array
    {
        $setup = $this->setup($year);
        $percentage = (float) ($setup['base_percentages'][$scope] ?? $setup['base_percentages']['other']);
        if ($setup['net_monthly_minimum_wage'] === null) {
            throw new \InvalidArgumentException("{$setup['year']} yılı için net asgari ücret tanımlı değil.");
        }

        $baseAmount = round($setup['net_monthly_minimum_wage'] * $percentage / 100, 2);
        $additions = [];

        if (in_array($scope, ['ek1', 'ek2'], true)) {
            foreach ([['permits', $permitTopicKeys], ['licenses', $licenseTopicKeys]] as [$kind, $keys]) {
                $topicsByKey = collect($setup[$kind])->keyBy('key');
                foreach ($keys as $key) {
                    $topic = $topicsByKey->get($key);
                    if (!$topic) continue;
                    $fee = $topic['fees'][$scope] ?? $topic['fees']['standard'] ?? null;
                    if (!$fee) continue;

                    $unitNetFee = (float) $fee['net'];
                    $addition = round($unitNetFee * $setup['topic_fee_percent'] / 100, 2);
                    $additions[] = [
                        'type' => $kind === 'permits' ? 'İzin' : 'Lisans',
                        'key' => $topic['key'],
                        'label' => $topic['label'],
                        'unit_net_fee' => round($unitNetFee, 2),
                        'percentage' => $setup['topic_fee_percent'],
                        'amount' => $addition,
                    ];
                }
            }
        }

        $topicAddition = round(array_sum(array_column($additions, 'amount')), 2);

        return [
            'year' => $setup['year'],
            'fee_catalog_year' => $setup['fee_catalog_year'],
            'net_monthly_minimum_wage' => $setup['net_monthly_minimum_wage'],
            'scope' => $scope,
            'base_percentage' => $percentage,
            'base_amount' => $baseAmount,
            'permit_topic_keys' => array_values($permitTopicKeys),
            'license_topic_keys' => array_values($licenseTopicKeys),
            'topic_additions' => $additions,
            'topic_addition_total' => $topicAddition,
            'minimum_net_amount' => round($baseAmount + $topicAddition, 2),
        ];
    }
}
