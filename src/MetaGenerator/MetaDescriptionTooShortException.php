<?php

declare(strict_types=1);

namespace Yohns\MetaGen;

class MetaDescriptionTooShortException extends \RuntimeException {
	public function __construct(
		private readonly array $data,
		string $message = 'Meta description too short',
	) {
		parent::__construct($message);
	}

	public function getData(): array {
		return $this->data;
	}
}
