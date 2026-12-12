<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\AuditLog;

use OCA\Files_FullTextSearch\AuditLog\Operation;
use Test\TestCase;

class OperationTest extends TestCase {
	public function testOperationIdsMatchServerFormat(): void {
		foreach (Operation::cases() as $operation) {
			$this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $operation->value);
			$this->assertStringStartsWith('files_fulltextsearch.', $operation->value);
		}
	}

	public function testEventCarriesMessageParametersAndOperation(): void {
		$event = Operation::SettingsUpdated->event('Files full text search settings were changed: %s', ['keys' => 'files_pdf']);

		$this->assertSame('Files full text search settings were changed: %s', $event->getLogMessage());
		$this->assertSame(['keys' => 'files_pdf'], $event->getParameters());
		$this->assertFalse($event->getObfuscateParameters());
		$this->assertSame(Operation::SettingsUpdated->value, $event->getOperation());
	}

	public function testNullParameterBecomesEmptyString(): void {
		$event = Operation::SettingsUpdated->event('%s', ['keys' => null]);

		$this->assertSame(['keys' => ''], $event->getParameters());
	}
}
