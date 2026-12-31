<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Class for converting files between different file formats using flask rest server.
 *
 * @package    fileconverter_flasksoffice
 * @copyright  2020 Mirko Otto
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace fileconverter_flasksoffice;

use core\http_client;
use core_files\conversion;
use core_files\converter_interface;
use GuzzleHttp\Exception\GuzzleException;
use moodle_exception;
use Psr\Http\Message\ResponseInterface;
use stored_file;

/**
 * Class for converting files between different formats using flask rest server.
 *
 * @package    fileconverter_flasksoffice
 * @copyright  2020 Mirko Otto
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class converter implements converter_interface {
    /** @var array List of supported import file formats. */
    private static array $imports = [
        // Document file formats.
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'rtf' => 'application/rtf',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'html' => 'text/html',
        'txt' => 'text/plain',
        // Spreadsheet file formats.
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'csv' => 'text/csv',
        // Presentation file formats.
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
        // Image file formats.
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'bmp' => 'image/bmp',
        'tiff' => 'image/tiff',
        'tif' => 'image/tiff',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
    ];

    /** @var array List of supported export file formats. */
    private static array $exports = [
        'pdf' => 'application/pdf',
    ];

    /** @var object Plugin configuration. */
    private object $config;

    /** @var string The base API URL. */
    private string $baseurl;

    /** @var int Request timeout in seconds. */
    private int $timeout;

    /** @var http_client|null Optional injected HTTP client (helpful for PHPUnit mocking). */
    private ?http_client $httpclient;

    /**
     * Class constructor.
     *
     * @param http_client|null $httpclient Optional custom Guzzle/Moodle HTTP client.
     */
    public function __construct(?http_client $httpclient = null) {
        $this->config = (object) get_config('fileconverter_flasksoffice');
        $this->baseurl = rtrim((string) ($this->config->flasksofficeurl ?? ''), '/');
        $this->timeout = max(5, (int) ($this->config->timeout ?? 60));
        $this->httpclient = $httpclient;
    }

    /**
     * Masks sensitive configuration details from error messages before logging or displaying.
     *
     * @param string $message Raw error message.
     * @return string Sanitized error message.
     */
    private function sanitize_error_message(string $message): string {
        $apikey = trim((string) ($this->config->apikey ?? ''));
        if ($apikey !== '') {
            $message = str_replace($apikey, '***REDACTED***', $message);
        }

        if ($this->baseurl !== '') {
            $message = str_replace($this->baseurl, '[CONVERTER_URL]', $message);
        }

        return $message;
    }

    /**
     * Returns a configured Moodle Guzzle HTTP client instance.
     *
     * @return http_client
     */
    private function get_http_client(): http_client {
        if ($this->httpclient === null) {
            $options = [
                'base_uri' => $this->baseurl . '/',
                'connect_timeout' => 10,
                'http_errors' => false,
            ];

            if (!empty($this->config->apikey)) {
                $options['headers'] = [
                    'Authorization' => 'Bearer ' . trim((string) $this->config->apikey),
                ];
            }

            $this->httpclient = new http_client($options);
        }
        return $this->httpclient;
    }

    /**
     * Central Guzzle request wrapper that converts GuzzleExceptions into moodle_exception.
     *
     * @param string $method HTTP method (GET, POST, etc.).
     * @param string $uri Relative URI path (resolved against base_uri).
     * @param array $options Guzzle request options.
     * @param string $errorstring Language string key used if the request fails.
     * @return ResponseInterface
     * @throws moodle_exception
     */
    private function request_server(string $method, string $uri, array $options, string $errorstring): ResponseInterface {
        try {
            return $this->get_http_client()->request($method, $uri, $options);
        } catch (GuzzleException $e) {
            throw new moodle_exception(
                $errorstring,
                'fileconverter_flasksoffice',
                '',
                $this->sanitize_error_message($e->getMessage())
            );
        }
    }

    /**
     * Whether the plugin is configured and requirements are met.
     *
     * @return bool
     */
    public static function are_requirements_met(): bool {
        $url = get_config('fileconverter_flasksoffice', 'flasksofficeurl');
        if (empty($url)) {
            debugging('fileconverter_flasksoffice configuration not set');
            return false;
        }

        return true;
    }

    /**
     * Check if the conversion server is available.
     *
     * @return void
     * @throws moodle_exception
     */
    private function check_conversion_server(): void {
        $response = $this->request_server('GET', '', ['timeout' => 10], 'missingconversionserver');

        if ($response->getStatusCode() !== 200 || trim((string) $response->getBody()) !== 'OK') {
            throw new moodle_exception(
                'missingconversionserver',
                'fileconverter_flasksoffice',
                '',
                'HTTP ' . $response->getStatusCode()
            );
        }
    }

    /**
     * Upload the file and convert it on the conversion server.
     *
     * @param stored_file $filetobeconverted File to be converted.
     * @param string $ch7 First seven characters of the file object contenthash.
     * @return string
     * @throws moodle_exception
     */
    private function upload_convert_file(stored_file $filetobeconverted, string $ch7): string {
        $originalname = $filetobeconverted->get_filename();
        if (strpos($originalname, '.') === false) {
            throw new moodle_exception('missingfileextension', 'fileconverter_flasksoffice');
        }

        $filehandle = $filetobeconverted->get_content_file_handle();
        if (!$filehandle) {
            throw new moodle_exception('missingfilepath', 'fileconverter_flasksoffice');
        }

        try {
            $response = $this->request_server('POST', 'upload', [
                'timeout' => $this->timeout,
                'multipart' => [
                    [
                        'name' => 'file',
                        'contents' => $filehandle,
                        'filename' => $ch7 . $originalname,
                    ],
                ],
            ], 'curlerrno');
        } finally {
            if (is_resource($filehandle)) {
                fclose($filehandle);
            }
        }

        $statuscode = $response->getStatusCode();
        $rawresponse = (string) $response->getBody();

        if ($statuscode !== 200) {
            debugging('flasksoffice HTTP error ' . $statuscode . ': ' . $this->sanitize_error_message($rawresponse), DEBUG_DEVELOPER);
            throw new moodle_exception(
                'conversionfailed',
                'fileconverter_flasksoffice',
                '',
                'HTTP ' . $statuscode
            );
        }

        $json = json_decode($rawresponse, true);
        if (!is_array($json)) {
            debugging('flasksoffice invalid JSON: ' . $this->sanitize_error_message($rawresponse), DEBUG_DEVELOPER);
            throw new moodle_exception('jsonerror', 'fileconverter_flasksoffice', '', 'Invalid JSON response');
        }

        if (!empty($json['error'])) {
            $errcode = $json['error']['code'] ?? 'unknown';
            $errmsg = $json['error']['message'] ?? '';
            debugging('flasksoffice error response: ' . $this->sanitize_error_message($rawresponse), DEBUG_DEVELOPER);
            throw new moodle_exception('jsonerror', 'fileconverter_flasksoffice', '', $errcode . ': ' . $errmsg);
        }

        $convfail = $json['result']['doc-conv-failed'] ?? null;
        if ($convfail === 'TimeoutExpired' || $convfail === 'LibreOfficeError') {
            debugging('flasksoffice doc-conv-failed: ' . $convfail, DEBUG_DEVELOPER);
            throw new moodle_exception('conversionfailed', 'fileconverter_flasksoffice', '', $convfail);
        }

        if (empty($json['result']['pdf']) || !is_string($json['result']['pdf'])) {
            debugging('flasksoffice missing PDF path: ' . $this->sanitize_error_message($rawresponse), DEBUG_DEVELOPER);
            throw new moodle_exception('conversionfailed', 'fileconverter_flasksoffice', '', 'Missing PDF path in server response');
        }

        return $json['result']['pdf'];
    }

    /**
     * Sanitizes the remote file path returned by the server to prevent path traversal.
     *
     * @param string $jsonfile Remote file location.
     * @return string
     * @throws moodle_exception
     */
    private function sanitize_remote_path(string $jsonfile): string {
        $normalized = str_replace('\\', '/', trim($jsonfile));
        $segments = array_filter(explode('/', $normalized), static fn(string $seg): bool => $seg !== '');

        if (empty($segments) || in_array('..', $segments, true) || in_array('.', $segments, true)) {
            throw new moodle_exception('downloadfailed', 'fileconverter_flasksoffice', '', 'Invalid remote file path');
        }

        return implode('/', $segments);
    }

    /**
     * Download a converted file to a local destination.
     *
     * @param string $remotepath Sanitized relative remote file path.
     * @param string $downloadto Location to store downloaded file locally.
     * @return void
     * @throws moodle_exception
     */
    private function download_converted_file(string $remotepath, string $downloadto): void {
        $response = $this->request_server('GET', $remotepath, [
            'sink' => $downloadto,
            'timeout' => min(30, $this->timeout),
            'allow_redirects' => ['max' => 5],
        ], 'downloadfailed');

        if ($response->getStatusCode() !== 200 || !file_exists($downloadto)) {
            throw new moodle_exception('downloadfailed', 'fileconverter_flasksoffice', '', 'HTTP ' . $response->getStatusCode());
        }
    }

    /**
     * Convert a document to a new format and return a conversion object relating to the conversion in progress.
     *
     * @param conversion $conversion The file to be converted.
     * @return static
     */
    public function start_document_conversion(conversion $conversion): static {
        $file = $conversion->get_sourcefile();
        $contenthash = $file->get_contenthash();
        $contenthashf7 = substr($contenthash, 0, 7);

        try {
            // Check if the conversion server is available.
            $this->check_conversion_server();

            // Upload the file and convert it on the conversion server.
            $jsonpdf = $this->upload_convert_file($file, $contenthashf7);
            $remotepath = $this->sanitize_remote_path($jsonpdf);

            // Extract filename safely and strip the 7-char contenthash prefix if present.
            $remotefilename = basename($remotepath);
            $cleanfilename = str_starts_with($remotefilename, $contenthashf7)
                ? substr($remotefilename, strlen($contenthashf7))
                : $remotefilename;
            if ($cleanfilename === '') {
                $cleanfilename = $remotefilename;
            }

            $tmp = make_request_directory();
            $downloadto = $tmp . '/' . $cleanfilename;

            // Download the converted file from conversion server.
            $this->download_converted_file($remotepath, $downloadto);

            $conversion->store_destfile_from_path($downloadto);
            $conversion->set('status', conversion::STATUS_COMPLETE);
            $conversion->update();
        } catch (\Exception $e) {
            $safemessage = $this->sanitize_error_message($e->getMessage());
            $conversion->set('status', conversion::STATUS_FAILED);
            $conversion->set('statusmessage', $safemessage);
            $conversion->update();
        } finally {
            // Trigger event.
            [$context, $course, $cm] = get_context_info_array($file->get_contextid());
            // Only if it is related to a course. Config test excluded.
            if (!is_null($course)) {
                $eventinfo = [
                    'context' => $context,
                    'courseid' => $course->id,
                    'other' => [
                        'sourcefileid' => $conversion->get('sourcefileid'),
                        'targetformat' => $conversion->get('targetformat'),
                        'id' => $conversion->get('id'),
                        'status' => $conversion->get('status'),
                    ],
                ];
                $event = \fileconverter_flasksoffice\event\document_conversion::create($eventinfo);
                $event->trigger();
            }
        }

        return $this;
    }

    /**
     * Workhorse method: Poll an existing conversion for status update. If conversion has succeeded, download the result.
     *
     * @param conversion $conversion The file to be converted.
     * @return static
     */
    public function poll_conversion_status(conversion $conversion): static {
        if ($conversion->get('status') == conversion::STATUS_COMPLETE
            || $conversion->get('status') == conversion::STATUS_FAILED) {
            return $this;
        }
        return $this->start_document_conversion($conversion);
    }

    /**
     * Generate and serve the test document.
     *
     * @return void
     * @throws moodle_exception
     */
    public function serve_test_document(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $filerecord = [
            'contextid' => \context_system::instance()->id,
            'component' => 'test',
            'filearea' => 'fileconverter_flasksoffice',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'source.docx',
        ];

        $fs = get_file_storage();
        $testdocx = $fs->get_file(
            $filerecord['contextid'],
            $filerecord['component'],
            $filerecord['filearea'],
            $filerecord['itemid'],
            $filerecord['filepath'],
            $filerecord['filename']
        );

        if (!$testdocx) {
            $fixturefile = dirname(__DIR__) . '/tests/fixtures/source.docx';
            $testdocx = $fs->create_file_from_pathname($filerecord, $fixturefile);
        }

        $conversion = new conversion(0, (object) [
            'targetformat' => 'pdf',
        ]);

        $conversion->set_sourcefile($testdocx);
        $conversion->create();

        // Convert the doc file to pdf and send it direct to the browser.
        $this->start_document_conversion($conversion);
        if ($conversion->get('status') === conversion::STATUS_FAILED) {
            $errormsg = has_capability('moodle/site:config', \context_system::instance())
                ? ($conversion->get('statusmessage') ?: 'Testfile')
                : 'Testfile';
            throw new moodle_exception('conversionfailed', 'fileconverter_flasksoffice', '', $errormsg);
        }

        $testfile = $conversion->get_destfile();
        readfile_accel($testfile, 'application/pdf', true);
    }

    /**
     * Whether a file conversion can be completed using this converter.
     *
     * @param string $from The source type.
     * @param string $to The destination type.
     * @return bool
     */
    public static function supports($from, $to): bool {
        $imports = self::$imports;
        $exports = self::$exports;
        return isset($imports[$from]) && isset($exports[$to]);
    }

    /**
     * A list of the supported conversions.
     *
     * @return string
     */
    public function get_supported_conversions(): string {
        return implode(', ', array_keys(self::$imports));
    }
}
