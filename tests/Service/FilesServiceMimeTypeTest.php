<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\Service;

use OCA\Files_FullTextSearch\Service\FilesService;
use PHPUnit\Framework\Attributes\DataProvider;
use Test\TestCase;

class FilesServiceMimeTypeTest extends TestCase {
	private FilesService $service;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();

		$this->service = $this->getMockBuilder(FilesService::class)
			->disableOriginalConstructor()
			->onlyMethods([])
			->getMock();
	}

	public static function dataParseMimeType(): array {
		return [
			'json' => ['application/json', 'json', FilesService::MIMETYPE_TEXT],
			'plain text' => ['text/plain', 'txt', FilesService::MIMETYPE_TEXT],
			'xml' => ['application/xml', 'xml', FilesService::MIMETYPE_TEXT],
			'epub' => ['application/epub+zip', 'epub', FilesService::MIMETYPE_TEXT],
			'pdf' => ['application/pdf', 'pdf', FilesService::MIMETYPE_PDF],
			'zip' => ['application/zip', 'zip', FilesService::MIMETYPE_ZIP],
			'office' => ['application/vnd.oasis.opendocument.text', 'odt', FilesService::MIMETYPE_OFFICE],
			'image' => ['image/png', 'png', ''],
		];
	}

	#[DataProvider('dataParseMimeType')]
	public function testParseMimeType(string $mimeType, string $extension, string $expected): void {
		$this->assertSame($expected, self::invokePrivate($this->service, 'parseMimeType', [$mimeType, $extension]));
	}
}
