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
     * A gap is shown if two values are further apart than check interval * GAP_FACTOR + step of the data
     */
    const GAP_FACTOR = 1.5;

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
    public function setCheckInterval($checkInterval) {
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
        $options = $this->getBaseRequestOptions();
        $options['target'] = sprintf(
            '%s.%s',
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

        $rawData = null;
        if (!$this->hideNullValues) {
            // keepLastValue() fills every gap, so the gaps have to be detected on the raw values
            $rawOptions = $options;
            $rawOptions['target'] = sprintf(
                '%s.%s',
                $this->GraphiteConfig->getGraphitePrefix(),
                $GraphiteMetric->getMetricPath()
            );
            $rawData = $this->sendRequest($rawOptions);
        }

        return $this->normalizeData($this->sendRequest($options), $rawData);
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
     * @param array|null $rawData Response of the raw metric (without functions) to detect gaps, if $data is derived (counter)
     * @return array
     */
    private function normalizeData($data, $rawData = null) {
        $normalizedData = [];

        if (is_array($data)) {
            foreach ($data as $index => $metric) {
                if (!$this->hideNullValues) {
                    $rawDatapoints = $metric['datapoints'];
                    if (is_array($rawData) && isset($rawData[$index]['datapoints'])) {
                        $rawDatapoints = $rawData[$index]['datapoints'];
                    }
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
     * Graphite returns one datapoint per step (Whisper resolution or the consolidation to maxDataPoints) and null,
     * if there is no value for this step. A service with a check interval of 300 seconds and a Whisper resolution
     * of 60 seconds has 4 null values between two real values - this is no gap, the line should be connected.
     *
     * This method detects the gaps based on the real distance between two values, so it works with any
     * Whisper storage schema (e.g. 10s, 60s, 5m, multiple archives or whisper files with different resolutions):
     * - Distance <= check interval * GAP_FACTOR + step: null values are removed, the line gets connected
     * - Distance > check interval * GAP_FACTOR + step: the check did not deliver data, the first and the last
     *   null value of the gap are kept, so the line gets interrupted
     *
     * @param array $datapoints [[value, timestamp], ...] the values to return
     * @param array $rawDatapoints [[value, timestamp], ...] to detect the gaps (same as $datapoints, or the raw values of a derived series)
     * @return array
     */
    private function applyGaps(array $datapoints, array $rawDatapoints) {
        $count = count($datapoints);
        if ($count === 0) {
            return [];
        }

        $step = 0;
        if (count($rawDatapoints) >= 2) {
            $step = $rawDatapoints[1][1] - $rawDatapoints[0][1];
        }
        // Graphite puts each value into the slot of its step, so the distance between two regular checks
        // can be up to one step longer than the check interval (e.g. check interval 1800s with a step of 1620s
        // results in distances of 1620s and 3240s without any missing check)
        $gapThreshold = max($this->checkInterval * self::GAP_FACTOR + $step, $step * self::GAP_FACTOR);

        $valueTimestamps = [];
        foreach ($rawDatapoints as $rawDatapoint) {
            if ($rawDatapoint[0] !== null) {
                $valueTimestamps[] = $rawDatapoint[1];
            }
        }

        $firstTimestamp = $datapoints[0][1];
        $lastTimestamp = $datapoints[$count - 1][1];

        if (empty($valueTimestamps)) {
            if ($gapThreshold > 0 && $lastTimestamp - $firstTimestamp > $gapThreshold) {
                // No data at all in this time range
                return [[null, $firstTimestamp], [null, $lastTimestamp]];
            }
            return [];
        }

        // Collect all gaps as [from, to] - all timestamps between from and to (exclusive) are part of the gap
        $gaps = [];
        if ($valueTimestamps[0] - $firstTimestamp > $gapThreshold) {
            // No data at the start of the time range
            $gaps[] = [$firstTimestamp - 1, $valueTimestamps[0]];
        }
        for ($i = 1, $size = count($valueTimestamps); $i < $size; $i++) {
            if ($valueTimestamps[$i] - $valueTimestamps[$i - 1] > $gapThreshold) {
                $gaps[] = [$valueTimestamps[$i - 1], $valueTimestamps[$i]];
            }
        }
        $lastValueTimestamp = $valueTimestamps[count($valueTimestamps) - 1];
        if ($lastTimestamp - $lastValueTimestamp > $gapThreshold) {
            // No data at the end of the time range (check does not deliver data anymore)
            $gaps[] = [$lastValueTimestamp, $lastTimestamp + 1];
        }

        $isInGap = function ($timestamp) use ($gaps) {
            foreach ($gaps as $gap) {
                if ($timestamp > $gap[0] && $timestamp < $gap[1]) {
                    return true;
                }
            }
            return false;
        };

        $result = [];
        for ($i = 0; $i < $count; $i++) {
            $timestamp = $datapoints[$i][1];
            if ($isInGap($timestamp)) {
                // Only the first and the last null value of a gap are required to interrupt the line in the graph
                $prevInGap = $i > 0 && $isInGap($datapoints[$i - 1][1]);
                $nextInGap = $i < $count - 1 && $isInGap($datapoints[$i + 1][1]);
                if (!$prevInGap || !$nextInGap) {
                    $result[] = [null, $timestamp];
                }
                continue;
            }

            if ($datapoints[$i][0] === null) {
                // Regular null value between two checks - no gap
                continue;
            }
            $result[] = $datapoints[$i];
        }

        return $result;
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
