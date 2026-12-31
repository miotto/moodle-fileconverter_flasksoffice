<?php
// This file is part of Moodle - http://moodle.org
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
// along with Moodle.  If not, see <http://gnu.org>.

namespace fileconverter_flasksoffice;

use advanced_testcase;
use core\http_client;
use core_files\conversion;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use moodle_exception;

/**
 * PHPUnit tests for fileconverter_flasksoffice converter.
 *
 * @package    fileconverter_flasksoffice
 * @copyright  2026 Mirko Otto
 * @license    http://gnu.org GNU GPL v3 or later
 * @covers     \fileconverter_flasksoffice\converter
 */
final class converter_test extends advanced_testcase {

    /**
     * Helper to build a converter instance with a mocked Guzzle response queue.
     *
     * @param array $responses Queue of PSR-7 Responses or Exceptions.
     * @return converter
     */
    private function create_mocked_converter(array $responses): converter {
        $mock = new MockHandler($responses);
        $handlerstack = HandlerStack::create($mock);
        $client = new http_client(['handler' => $handlerstack, 'http_errors' => false]);
        return new converter($client);
    }

    /**
     * Helper to create a dummy source stored_file in system context.
     *
     * @param string $filename Source filename.
     * @return \stored_file
     */
    private function create_dummy_source_file(string $filename = 'sample.docx'): \stored_file {
        $fs = get_file_storage();
        return $fs->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'test',
            'filearea' => 'unittest',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], 'Dummy DOCX content');
    }

    /**
     * Test a complete successful end-to-end document conversion workflow.
     */
    public function test_successful_end_to_end_conversion(): void {
        $this->resetAfterTest();

        set_config('flasksofficeurl', 'https://intern.local', 'fileconverter_flasksoffice');
        set_config('apikey', 'valid-token-123', 'fileconverter_flasksoffice');

        $sourcefile = $this->create_dummy_source_file('report.docx');
        $ch7 = substr($sourcefile->get_contenthash(), 0, 7);
        $remotepdfpath = 'converted/' . $ch7 . 'report.pdf';
        $fakepdfcontent = "%PDF-1.4\n%Fake converted PDF binary content\n%%EOF";

        $converter = $this->create_mocked_converter([
            // 1. Server health check response.
            new Response(200, [], 'OK'),
            // 2. Upload and conversion JSON response.
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'result' => [
                    'pdf' => $remotepdfpath,
                ],
            ])),
            // 3. Download response of the generated PDF.
            new Response(200, ['Content-Type' => 'application/pdf'], $fakepdfcontent),
        ]);

        $conversion = new conversion(0, (object) ['targetformat' => 'pdf']);
        $conversion->set_sourcefile($sourcefile);
        $conversion->create();

        $converter->start_document_conversion($conversion);

        $this->assertEquals(conversion::STATUS_COMPLETE, $conversion->get('status'));
        $destfile = $conversion->get_destfile();
        $this->assertNotFalse($destfile);
        $this->assertEquals($fakepdfcontent, $destfile->get_content());
    }

    /**
     * Ensure path traversal sequences in the server's PDF path are rejected.
     */
    public function test_remote_path_traversal_is_blocked(): void {
        $this->resetAfterTest();

        set_config('flasksofficeurl', 'https://intern.local', 'fileconverter_flasksoffice');

        $converter = $this->create_mocked_converter([
            new Response(200, [], 'OK'),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'result' => [
                    'pdf' => '../../etc/passwd',
                ],
            ])),
        ]);
        $sourcefile = $this->create_dummy_source_file();

        $conversion = new conversion(0, (object) ['targetformat' => 'pdf']);
        $conversion->set_sourcefile($sourcefile);
        $conversion->create();

        $converter->start_document_conversion($conversion);

        $this->assertEquals(conversion::STATUS_FAILED, $conversion->get('status'));
        $this->assertStringContainsString('Invalid remote file path', $conversion->get('statusmessage'));
    }

    /**
     * Ensure API keys and internal base URLs are masked in statusmessage on connection errors.
     */
    public function test_error_message_masks_sensitive_config(): void {
        $this->resetAfterTest();

        set_config('flasksofficeurl', 'https://intern.local', 'fileconverter_flasksoffice');
        set_config('apikey', 'super-secret-token-12345', 'fileconverter_flasksoffice');

        $request = new Request('GET', 'https://intern.local');
        $exception = new ConnectException(
            'cURL error 6: Could not resolve host https://intern.local with token super-secret-token-12345',
            $request
        );

        $converter = $this->create_mocked_converter([$exception]);
        $sourcefile = $this->create_dummy_source_file();

        $conversion = new conversion(0, (object) ['targetformat' => 'pdf']);
        $conversion->set_sourcefile($sourcefile);
        $conversion->create();

        $converter->start_document_conversion($conversion);

        $this->assertEquals(conversion::STATUS_FAILED, $conversion->get('status'));
        $statusmsg = $conversion->get('statusmessage');

        $this->assertStringNotContainsString('super-secret-token-12345', $statusmsg);
        $this->assertStringNotContainsString('https://intern.local', $statusmsg);
        $this->assertStringContainsString('***REDACTED***', $statusmsg);
        $this->assertStringContainsString('[CONVERTER_URL]', $statusmsg);
    }

    /**
     * Ensure raw server responses on HTTP errors are not leaked into statusmessage.
     */
    public function test_http_error_does_not_leak_raw_response(): void {
        $this->resetAfterTest();

        set_config('flasksofficeurl', 'https://intern.local', 'fileconverter_flasksoffice');
        set_config('apikey', 'secret-key-xyz', 'fileconverter_flasksoffice');

        $converter = $this->create_mocked_converter([
            new Response(200, [], 'OK'),
            new Response(500, [], 'Internal Traceback: /var/www/flask/app.py secret-key-xyz'),
        ]);
        $sourcefile = $this->create_dummy_source_file();

        $conversion = new conversion(0, (object) ['targetformat' => 'pdf']);
        $conversion->set_sourcefile($sourcefile);
        $conversion->create();

        $converter->start_document_conversion($conversion);

        $this->assertDebuggingCalled();

        $this->assertEquals(conversion::STATUS_FAILED, $conversion->get('status'));
        $statusmsg = $conversion->get('statusmessage');

        $this->assertStringContainsString('HTTP 500', $statusmsg);
        $this->assertStringNotContainsString('/var/www/flask/app.py', $statusmsg);
        $this->assertStringNotContainsString('secret-key-xyz', $statusmsg);
    }

    /**
     * Ensure serve_test_document exposes sanitized error details only to admins.
     */
    public function test_serve_test_document_capability_check(): void {
        $this->resetAfterTest();

        set_config('flasksofficeurl', 'https://intern.local', 'fileconverter_flasksoffice');

        // 1. Non-admin user should only see generic 'Testfile' fallback.
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $converter = $this->create_mocked_converter([
            new Response(503, [], 'Service Unavailable'),
        ]);

        try {
            $converter->serve_test_document();
            $this->fail('Expected moodle_exception was not thrown');
        } catch (moodle_exception $e) {
            $this->assertEquals('conversionfailed', $e->errorcode);
            $this->assertEquals('Testfile', $e->a);
        }

        // 2. Admin user should see the actual sanitized failure reason.
        $this->setAdminUser();

        $converteradmin = $this->create_mocked_converter([
            new Response(503, [], 'Service Unavailable'),
        ]);

        try {
            $converteradmin->serve_test_document();
            $this->fail('Expected moodle_exception was not thrown');
        } catch (moodle_exception $e) {
            $this->assertEquals('conversionfailed', $e->errorcode);
            $this->assertStringContainsString('HTTP 503', $e->a);
        }
    }
}
