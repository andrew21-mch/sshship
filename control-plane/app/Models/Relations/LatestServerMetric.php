<?php

namespace App\Models\Relations;

use App\Support\LatestServerMetricQuery;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Has-one latest metric row per server using index-friendly ORDER BY … LIMIT 1 (not latestOfMany).
 */
class LatestServerMetric extends HasOne
{
    /** @var list<int|string>|null */
    protected ?array $eagerServerIds = null;

    public function addEagerConstraints(array $models): void
    {
        $this->eagerServerIds = array_values($this->getKeys($models, $this->localKey));

        if ($this->eagerServerIds === []) {
            $this->eagerKeysWereEmpty = true;
        }
    }

    public function get($columns = ['*'])
    {
        if ($this->eagerServerIds !== null && $this->eagerServerIds !== []) {
            return LatestServerMetricQuery::collectionForServerIds(
                array_map('intval', $this->eagerServerIds),
            );
        }

        return parent::get($columns);
    }

    public function getResults()
    {
        if (is_null($this->getParentKey())) {
            return $this->getDefaultFor($this->parent);
        }

        return LatestServerMetricQuery::firstForServer((int) $this->getParentKey())
            ?: $this->getDefaultFor($this->parent);
    }
}
