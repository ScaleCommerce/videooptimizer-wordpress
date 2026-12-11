<?php
/**
 * Editor-facing messages of API errors.
 *
 * @package VideoOptimizer
 */

namespace ScaleCommerce\VideoOptimizer\Tests\Unit;

use ScaleCommerce\VideoOptimizer\Api\ApiException;

final class ApiExceptionTest extends TestCase {

	public function test_video_page_refusal_explains_that_the_file_is_needed(): void {
		$e = new ApiException( 'refused', 400, null, 'source_url_video_platform' );

		$message = $e->user_message();

		$this->assertStringContainsString( 'YouTube links point to a web page, not to the video file.', $message );
		$this->assertStringContainsString( 'YouTube Studio', $message );
		$this->assertSame( 'source_url_video_platform', $e->api_code() );
	}

	public function test_other_bad_requests_keep_the_upstream_text(): void {
		$e = new ApiException( 'Something else is wrong', 400, null, 'other_code' );

		$this->assertSame( 'Something else is wrong', $e->user_message() );
	}
}
