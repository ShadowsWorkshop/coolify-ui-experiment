{{-- Requests over time: one line of the requests per bucket. Updated by the `refreshChartData-{chartId}-status` event
     (`timeSeries`). Expects `$chartId` and `$series` in scope. --}}
<x-ui.area-chart label="Requests over the selected range" class="metric-chart" height="14rem" wire:ignore wire:key="{{ $chartId }}-requests"
    empty-text="No request traffic in this range. Try a wider range or other filters."
    x-data="metricChart({{ \Illuminate\Support\Js::from([
        'event' => 'refreshChartData-'.$chartId.'-status', 'kind' => 'count', 'range' => 'range', 'emptyWhenZero' => true,
        'lines' => [['key' => 'requests', 'name' => 'Requests', 'field' => 'timeSeries.requests', 'times' => 'timeSeries.categories']],
        'initial' => ['timeSeries' => ['categories' => array_column($series, 'bucket'), 'requests' => $this->requestsSpark()]],
    ]) }})" />
