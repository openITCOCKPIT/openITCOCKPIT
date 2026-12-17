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

namespace itnovum\openITCOCKPIT\Core\NodeJS;


use App\itnovum\openITCOCKPIT\Core\Charts\AreaChart;
use App\itnovum\openITCOCKPIT\Core\Utils\Text;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\RequestOptions;

class ChartRenderClient {

    /**
     * @var Client
     */
    private $Client;

    /**
     * @var string
     */
    private $address = 'http://127.0.0.1:7084/';

    /**
     * @var string
     * Chart title
     * empty title '' will be hidden in chart
     */
    private $title = '';

    /**
     * @var int
     */
    private $width = 1000; //800;

    /**
     * @var int
     */
    private $height = 400; //350;

    /**
     * @var int
     */
    private $startTimestamp = 0;

    /**
     * @var string
     */
    private $timezone;

    /**
     * @var int
     */
    private $endTimestamp = 0;

    /**
     * 'light' or 'dark'
     * @var string
     */
    private $theme = 'light';

    public function __construct() {
        $address = env('OITC_PUPPETEER_ADDRESS', null);
        if (!empty($address)) {
            $this->address = $address;
        }

        $this->timezone = date_default_timezone_get();

        $this->Client = new Client([
            'base_uri' => $this->address,
            'proxy'    => [
                'http'  => '',
                'https' => ''
            ]
        ]);
    }

    /**
     * @param string $title
     */
    public function setTitle($title) {
        $this->title = $title;
    }

    /**
     * @param int $width
     */
    public function setWidth($width) {
        $this->width = $width;
    }

    /**
     * @param int $height
     */
    public function setHeight($height) {
        $this->height = $height;
    }

    /**
     * @param int $timestamp
     */
    public function setGraphStartTimestamp($timestamp) {
        $this->startTimestamp = $timestamp;
    }

    /**
     * @param int $timestamp
     */
    public function setGraphEndTimestamp($timestamp) {
        $this->endTimestamp = $timestamp;
    }

    public function setTheme(string $theme) {
        $this->theme = $theme;
    }

    /**
     * This timezone will be sent to the ChartRenderServer
     * The ChartRenderServer itself is responsible for timezone handlin !
     * @param string $tz
     * @return void
     */
    public function setTimezone(string $tz) {
        $this->timezone = $tz;
    }

    /**
     * @return int
     */
    public function getGraphStartAsISO() {
        if ($this->startTimestamp === 0) {
            $this->startTimestamp = time();
        }
        return date('c', $this->startTimestamp);
    }

    /**
     * @return int
     */
    public function getGraphEndAsISO() {
        if ($this->endTimestamp === 0) {
            $this->endTimestamp = time();
        }
        return date('c', $this->endTimestamp);
    }

    /**
     * @param array $data
     * @param bool $usePhpRenderer
     * @return string binary png image
     */
    public function getAreaChartAsPngStream($data, bool $usePhpRenderer = true) {
        if ($usePhpRenderer) {
            try {
                $Chart = new AreaChart($this->width, $this->height);
                $Chart->setTitle($this->title);
                $Chart->setXStart($this->startTimestamp);
                $Chart->setXEnd($this->endTimestamp);
                $Chart->setGapThreshold((3600 * 5)); // Make a gap in the chart, if is the timespan between two data points is more than 5 hours
                $Chart->setTheme($this->theme);
                $series1 = [];
                $series2 = [];
                $unit1 = !empty($data[0]['datasource']['unit']) ? $data[0]['datasource']['unit'] : '';
                $unit2 = !empty($data[1]['datasource']['unit']) ? $data[1]['datasource']['unit'] : '';
                $legend1 = !empty($data[0]['datasource']['label']) ? $data[0]['datasource']['label'] : '';
                $legend2 = !empty($data[1]['datasource']['label']) ? $data[1]['datasource']['label'] : '';
                $legend1 = Text::truncateMiddle($legend1, 70);
                $legend2 = Text::truncateMiddle($legend2, 70);

                foreach ($data[0]['data'] as $ts => $val) {
                    $series1[] = [
                        'timestamp' => $ts,
                        'value'     => $val,
                    ];
                }
                if (!empty($data[1]['data'])) {
                    foreach ($data[1]['data'] as $ts => $val) {
                        $series2[] = [
                            'timestamp' => $ts,
                            'value'     => $val,
                        ];
                    }
                }

                $Chart->setData($series1, $series2);
                $Chart->setY1Unit($unit1);
                $Chart->setY2Unit($unit2);
                $Chart->setLegend($legend1, $legend2);

                return $Chart->getImageAsPngStream();
            } catch (\Exception $e) {
                $ErrorImage = new ErrorImage($this->width, $this->height);
                $ErrorImage->setHeadline(sprintf(
                    'Error: %s %s',
                    $e->getCode(),
                    $e->getMessage()
                ));
                $ErrorImage->setErrorText($e->getMessage());

                return $ErrorImage->getImageAsPngStream();
            } catch (\Throwable $e) {
                $ErrorImage = new ErrorImage($this->width, $this->height);
                $ErrorImage->setHeadline(sprintf(
                    'Error: %s %s',
                    $e->getCode(),
                    $e->getMessage()
                ));
                $ErrorImage->setErrorText($e->getMessage());

                return $ErrorImage->getImageAsPngStream();
            }
        }

        // blow is the deprecated Puppeteer based ChartRender Server.
        // This use a Chrome browser to render ChartJS Charts as PNG image - but it is super slow and CPU heavy.
        try {
            $response = $this->Client->post('/area_chart', [
                RequestOptions::JSON => [
                    'data'     => $this->timestampToDate($data),
                    'settings' => [
                        'width'       => $this->width,
                        'height'      => $this->height,
                        'title'       => $this->title,
                        'graph_start' => $this->getGraphStartAsISO(),
                        'graph_end'   => $this->getGraphEndAsISO(),
                        'timezone'    => $this->timezone,
                    ]
                ]
            ]);
            return $response->getBody()->getContents();
        } catch (ClientException $e) {
            $response = $e->getResponse();
            $ErrorImage = new ErrorImage($this->width, $this->height);
            $ErrorImage->setHeadline(sprintf(
                'Error: %s %s',
                $response->getStatusCode(),
                $response->getReasonPhrase()
            ));
            //debug(strip_tags($response->getBody()->getContents()));
            $ErrorImage->setErrorText($response->getBody()->getContents());

            return $ErrorImage->getImageAsPngStream();
        } catch (ConnectException $e) {
            $ErrorImage = new ErrorImage($this->width, $this->height);
            $ErrorImage->setHeadline(sprintf(
                'Error: Could not connect'
            ));
            $ErrorImage->setErrorText($e->getMessage());
            return $ErrorImage->getImageAsPngStream();
        } catch (NetworkTimeoutException $e) {
            $ErrorImage = new ErrorImage($this->width, $this->height);
            $ErrorImage->setHeadline(sprintf(
                'Error: Network timeout'
            ));
            $ErrorImage->setErrorText($e->getMessage());
            return $ErrorImage->getImageAsPngStream();
        } catch (\Exception $e) {
            $ErrorImage = new ErrorImage($this->width, $this->height);
            $ErrorImage->setHeadline(sprintf(
                'Unknown error.'
            ));
            $ErrorImage->setErrorText($e->getMessage());
            return $ErrorImage->getImageAsPngStream();
        }
    }

    /**
     * @param $data
     * @return array
     */
    private function timestampToDate($data) {
        $result = [];
        foreach ($data as $index => $gauge) {
            $result[$index] = [
                'datasource' => $gauge['datasource'],
                'data'       => []
            ];
            foreach ($gauge['data'] as $timestamp => $value) {
                //ISO date for metric values
                $result[$index]['data'][date('c', $timestamp)] = $value;
            }
        }
        return $result;
    }

}
