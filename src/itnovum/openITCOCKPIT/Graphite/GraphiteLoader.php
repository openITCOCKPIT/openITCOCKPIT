<?php
// Copyright (C) 2015-2025  it-novum GmbH
// Copyright (C) 2025-today AVENDIS GmbH
//
// This file is dual licensed
//
// 1.
//     This program is free software: you can redistribute it and/or modify
//     it under the terms of the GNU General Public License as published by
//     the Free Software Foundation, version 3 of the License.
//
//     This program is distributed in the hope that it will be useful,
//     but WITHOUT ANY WARRANTY; without even the implied warranty of
//     MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//     GNU General Public License for more details.
//
//     You should have received a copy of the GNU General Public License
//     along with this program.  If not, see <http://www.gnu.org/licenses/>.
//
// 2.
//     If you purchased an openITCOCKPIT Enterprise Edition you can use this file
//     under the terms of the openITCOCKPIT Enterprise Edition license agreement.
//     License agreement and license key will be shipped with the order
//     confirmation.

namespace itnovum\openITCOCKPIT\Graphite;


use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;

class GraphiteLoader {

    /**
     * @var GraphiteConfig
     */
    private $GraphiteConfig;

    /**
     * @var bool
     */
    private $hideNullValues = true;

    /**
     * @var string
     * Start time in seconds
     */
    private $from = 3600;

    /**
     * @var bool
     */
    private $useAbsoluteDate = false;

    /**
     * @var int
     * Start timestamp
     */
    private $start = 0;

    /**
     * @var int
     * End timestamp
     */
    private $end = 0;

    /**
     * @var bool
     */
    private $useJsTimestamp = false;

    /**
     * @var bool
     */
    private $useIsoTimestamp = false;

    /**
     * @var int
     */
    private $maxDataPoints = 20000;

    /**
     * @var bool
     */
    private $debug = false;

    /**
     * Tolerance for late checks, before the distance between two values counts as a gap
     */
    const GAP_TOLERANCE_FACTOR = 1.5;

    /**
     * Check interval of the service in seconds, used to detect gaps if hideNullValues is false.
     * 0 = unknown, only the step of the data is used
     *
     * @var int
     */
    private $checkInterval = 0;

    /**
     * GraphiteLoader constructor.
     * @param GraphiteConfig $GraphiteConfig
     */
    public function __construct(GraphiteConfig $GraphiteConfig, $debug = false) {
        $this->GraphiteConfig = $GraphiteConfig;
        $this->debug = $debug;
    }

    /**
     * @return bool
     */
    public function isNullValueHidden() {
        return $this->hideNullValues;
    }

    /**
     * @param bool $hideNullValues
     */
    public function setHideNullValues($hideNullValues) {
        $this->hideNullValues = (bool)$hideNullValues;
    }

    /**
     * @param $useJsTimestamp
     * @return bool
     */
    public function setUseJsTimestamp($useJsTimestamp) {
        return $this->useJsTimestamp = (bool)$useJsTimestamp;
    }

    /**
     * @param $useIsoTimestamp
     * @return bool
     */
    public function setUseIsoTimestamp($useIsoTimestamp) {
        return $this->useIsoTimestamp = (bool)$useIsoTimestamp;
    }

    /**
     * @param int $from
     * Start value in seconds from now
     */
    public function setFrom($from) {
        $this->useAbsoluteDate = false;
        $this->from = (int)$from;
    }

    /**
     * @return bool
     */
    public function isUseJsTimestamp() {
        return $this->useJsTimestamp;
    }

    /**
     * @return bool
     */
    public function isUseIsoTimestamp() {
        return $this->useIsoTimestamp;
    }

    /**
     * @param int $start
     * @param int $end
     */
    public function setAbsoluteDate($start, $end) {
        $this->useAbsoluteDate = true;
        $this->start = $start;
        $this->end = $end;
    }

    /**
     * @return int
     */
    public function getMaxDataPoints() {
        return $this->maxDataPoints;
    }

    /**
     * @param int $maxDataPoints
     */
    public function setMaxDataPoints($maxDataPoints) {
        $this->maxDataPoints = $maxDataPoints;
    }

    /**
     * @param int $checkInterval in seconds
     */
    public function setCheckInterval($checkInterval): void {
        $this->checkInterval = max(0, (int)$checkInterval);
    }


    /**
     * @param array $proxySettings
     * @param array $queryOptions
     * @return Client
     */
    private function getHttpClient($proxySettings, $queryOptions) {
        $options = [
            'verify' => $this->GraphiteConfig->isIgnoreSslCertificate()
        ];
        if ($this->GraphiteConfig->isUseProxy() && !(empty($proxySettings['ipaddress']) & empty($proxySettings['port']))) {
            $options['proxy'] = [
                'http'  => sprintf('%s:%s', $proxySettings['ipaddress'], $proxySettings['port']),
                'https' => sprintf('%s:%s', $proxySettings['ipaddress'], $proxySettings['port'])
            ];
        } else {
            $options['proxy'] = [
                'http'  => '',
                'https' => ''
            ];
        }

        $options['query'] = $queryOptions;
        if (!isset($options['query']['tz'])) {
            // Query data from Graphite API in PHPs default timezone
            $options['query']['tz'] = date_default_timezone_get();
        }

        return new Client($options);
    }

    /**
     * @param GraphiteMetric $GraphiteMetric
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function getSeriesRaw(GraphiteMetric $GraphiteMetric) {
        return $this->normalizeData($this->sendRawRequest($GraphiteMetric));
    }

    /**
     * @param GraphiteMetric $GraphiteMetric
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function getSeriesAvg(GraphiteMetric $GraphiteMetric) {
        $options = $this->getBaseRequestOptions();
        $options['target'] = sprintf(
            'consolidateBy(%s.%s, "average")',
            $this->GraphiteConfig->getGraphitePrefix(),
            $GraphiteMetric->getMetricPath()
        );

        return $this->normalizeData($this->sendRequest($options));
    }

    /**
     * @param GraphiteMetric $GraphiteMetric
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function getSeriesMin(GraphiteMetric $GraphiteMetric) {
        $options = $this->getBaseRequestOptions();
        //$options['target'] = sprintf(
        //    'minSeries(%s.%s)',
        //    $this->GraphiteConfig->getGraphitePrefix(),
        //    $GraphiteMetric->getMetricPath()
        //);

        $options['target'] = sprintf(
            'consolidateBy(%s.%s, "min")',
            $this->GraphiteConfig->getGraphitePrefix(),
            $GraphiteMetric->getMetricPath()
        );

        return $this->normalizeData($this->sendRequest($options));
    }

    /**
     * @param GraphiteMetric $GraphiteMetric
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function getSeriesMax(GraphiteMetric $GraphiteMetric) {
        $options = $this->getBaseRequestOptions();
        $options['target'] = sprintf(
            'consolidateBy(%s.%s, "max")',
            $this->GraphiteConfig->getGraphitePrefix(),
            $GraphiteMetric->getMetricPath()
        );
        return $this->normalizeData($this->sendRequest($options));
    }

    /**
     * @param GraphiteMetric $GraphiteMetric
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function getSeriesAsCounter(GraphiteMetric $GraphiteMetric) {
        $options = $this->getBaseRequestOptions();

        $options['target'] = sprintf(
        //'scale(nonNegativeDerivative(keepLastValue(%s.%s)), 0.125)',
            'nonNegativeDerivative(keepLastValue(%s.%s))',
            $this->GraphiteConfig->getGraphitePrefix(),
            $GraphiteMetric->getMetricPath()
        );

        $rawResponse = null;
        if (!$this->hideNullValues) {
            // keepLastValue() fills all gaps, so the gaps are detected on the raw values
            $rawResponse = $this->sendRawRequest($GraphiteMetric);
        }

        return $this->normalizeData($this->sendRequest($options), $rawResponse);
    }

    /**
     * Requests the values of the metric without any Graphite functions
     *
     * @param GraphiteMetric $GraphiteMetric
     * @return array|string
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    private function sendRawRequest(GraphiteMetric $GraphiteMetric): array|string|null {
        $options = $this->getBaseRequestOptions();
        $options['target'] = sprintf(
            '%s.%s',
            $this->GraphiteConfig->getGraphitePrefix(),
            $GraphiteMetric->getMetricPath()
        );

        return $this->sendRequest($options);
    }

    /**
     * @return array
     */
    private function getBaseRequestOptions() {
        $options = [
            'format'        => 'json',
            'maxDataPoints' => $this->maxDataPoints
        ];

        if ($this->useAbsoluteDate) {
            $options['from'] = date('H:i_Ymd', $this->start);
            $options['until'] = date('H:i_Ymd', $this->end);
        } else {
            $options['from'] = sprintf('-%ss', $this->from);

        }

        if ($this->hideNullValues) {
            $options['noNullPoints'] = 'true';
        }

        return $options;
    }

    /**
     * @param array $options
     * @return string
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    private function sendRequest($options = []) {
        $client = $this->getHttpClient([], $options);
        $request = new Request('GET', $this->GraphiteConfig->getBaseUrl() . '/render');
        try {
            $response = $client->send($request);
        } catch (\Exception $e) {
            if ($e instanceof ClientException) {
                $response = $e->getResponse();
                $responseBody = $response->getBody()->getContents();
                return $responseBody;
            }
            return $e->getMessage();
        }

        if ($response->getStatusCode() == 200) {
            return \json_decode($response->getBody()->getContents(), true);
        }
    }

    /**
     * @param $data
     * @param array|null $rawResponse Raw values to detect the gaps, if $data is calculated (e.g. counter)
     * @return array
     */
    private function normalizeData($data, $rawResponse = null): array {
        $normalizedData = [];

        if (is_array($data)) {
            foreach ($data as $index => $metric) {
                if (!$this->hideNullValues) {
                    // Both requests use the same metric path, so the series have the same index
                    // $rawDatapoints are normally equal to $metric['datapoints'], only at counter data they are different and needed to evaluate the gaps
                    $rawDatapoints = $rawResponse[$index]['datapoints'] ?? $metric['datapoints'];
                    $metric['datapoints'] = $this->applyGaps($metric['datapoints'], $rawDatapoints);
                }

                foreach ($metric['datapoints'] as $datapoint) {
                    if ($this->hideNullValues && $datapoint[0] === null) {
                        continue;
                    }
                    $timestamp = $datapoint[1];
                    if ($this->debug) {
                        $normalizedData[date('d.m.Y H:i:s', $timestamp)] = $datapoint[0];
                    } else {
                        if ($this->useJsTimestamp) {
                            $timestamp = $timestamp * 1000;
                        }
                        if ($this->useIsoTimestamp) {
                            $timestamp = date('c', $timestamp);
                        }
                        $normalizedData[$timestamp] = $datapoint[0];
                    }

                }
            }
        }
        return $normalizedData;
    }

    /**
     *
     * @param array $datapoints [[value, timestamp], ...]
     * @param array $rawDatapoints [[value, timestamp], ...] to detect the gaps
     * @return array
     */
    private function applyGaps(array $datapoints, array $rawDatapoints): array {
        if (empty($datapoints)) {
            return [];
        }

        $step = $this->getStep($rawDatapoints);
        $gapThreshold = $this->getGapThreshold($step);
        $timestampsWithValue = $this->getTimestampsWithValue($rawDatapoints);

        $firstTimestamp = $datapoints[0][1];
        $lastTimestamp = end($datapoints)[1];

        if (empty($timestampsWithValue)) {
            if ($lastTimestamp - $firstTimestamp > $gapThreshold) {
                // No data in the whole time range
                return [[null, $firstTimestamp], [null, $lastTimestamp]];
            }
            return [];
        }

        $gaps = $this->getGaps($timestampsWithValue, $lastTimestamp, $gapThreshold);

        $result = [];
        $gapEnd = null;
        if ($timestampsWithValue[0] - $firstTimestamp > $gapThreshold) {
            // No data at the start of the time range
            $result[] = [null, $firstTimestamp];
            $gapEnd = $timestampsWithValue[0];
        }

        foreach ($datapoints as $datapoint) {
            $timestamp = $datapoint[1];
            if ($gapEnd !== null && $timestamp < $gapEnd) {
                continue;
            }
            $gapEnd = null;

            if ($datapoint[0] !== null) {
                //$datapoint[0] is a real value!
                $result[] = $datapoint;
            }

            if (isset($gaps[$timestamp])) {
                // here $datapoint[0]= null, if the timestamp ($datapoint[1]) is in the gaps[] then the the datatapoint is a gap
                $result[] = [null, $timestamp + $step];
                $gapEnd = $gaps[$timestamp];
            }
        }

        if ($gapEnd === PHP_INT_MAX) {
            // No data at the end of the time range. The auto refresh of the graph continues from the last timestamp.
            $result[] = [null, $lastTimestamp];
        }

        return $result;
    }

    /**
     * regular interval between checks in the data
     * @param array $datapoints [[value, timestamp], ...]
     * @return int Seconds between two datapoints
     */
    private function getStep(array $datapoints): int {
        if (count($datapoints) < 2) {
            return 0;
        }
        return $datapoints[1][1] - $datapoints[0][1];
    }

    /**
     * Graphite puts each value into the slot of its step, so two regular checks can be one step further apart
     * than the check interval.
     * Example: check interval 300s, step 60s => gap if two values are more than 300 * 1.5 + 60 = 510s apart
     *
     *
     * @param int $step
     * @return float Seconds between two values, from which on it is a gap
     */
    private function getGapThreshold($step): float {
        if ($this->checkInterval === 0) {
            // Check interval unknown
            return $step * self::GAP_TOLERANCE_FACTOR;
        }

        $expectedDistance = $this->checkInterval * self::GAP_TOLERANCE_FACTOR + $step;
        $minimumDistance = $step * self::GAP_TOLERANCE_FACTOR;
        return max($expectedDistance, $minimumDistance);
    }

    /**
     * all timestamps with realData
     * @param array $datapoints [[value, timestamp], ...]
     * @return int[]
     */
    private function getTimestampsWithValue(array $datapoints): array {
        $timestamps = [];
        foreach ($datapoints as $datapoint) {
            if ($datapoint[0] !== null) {
                $timestamps[] = $datapoint[1];
            }
        }
        return $timestamps;
    }

    /**
     * @param int[] $timestampsWithValue
     * @param int $lastTimestamp End of the time range
     * @param float $gapThreshold
     * @return array [timestamp of the last value before the gap => timestamp of the next value]
     */
    private function getGaps(array $timestampsWithValue, $lastTimestamp, $gapThreshold): array {
        $gaps = [];
        $previousTimestamp = null;
        foreach ($timestampsWithValue as $timestamp) {
            if ($previousTimestamp !== null && $timestamp - $previousTimestamp > $gapThreshold) {
                $gaps[$previousTimestamp] = $timestamp;
            }
            $previousTimestamp = $timestamp;
        }

        if ($lastTimestamp - $previousTimestamp > $gapThreshold) {
            // No data at the end of the time range, at end of  graph
            $gaps[$previousTimestamp] = PHP_INT_MAX;
        }

        return $gaps;
    }

    /**
     * @param string $hostUuid
     * @param string $serviceUuid
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function findMetricsByUuid($hostUuid, $serviceUuid) {
        $client = $this->getHttpClient([], [
            'query' => sprintf(
                '%s.%s.%s.*',
                $this->GraphiteConfig->getGraphitePrefix(),
                $hostUuid,
                $serviceUuid
            )
        ]);

        $request = new Request('GET', $this->GraphiteConfig->getBaseUrl() . '/metrics/find');
        try {
            $response = $client->send($request);
        } catch (\Exception $e) {
            return [];
        }

        $metrics = [];
        if ($response->getStatusCode() == 200) {
            foreach (\json_decode($response->getBody()->getContents(), true) as $metric) {
                $metrics[] = $metric['text'];
            }
        }

        return $metrics;
    }

}
