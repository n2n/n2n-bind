<?php
namespace n2n\bind\mapper\impl\string;

use n2n\bind\mapper\impl\SingleMapperAdapter;
use n2n\bind\plan\Bindable;
use n2n\bind\plan\BindBoundary;
use n2n\util\magic\MagicContext;
use n2n\validation\validator\impl\Validators;
use n2n\util\type\TypeConstraints;
use n2n\util\StringUtils;
use n2n\bind\mapper\MapperUtils;
use n2n\util\type\ArgUtils;
use n2n\util\uri\Url;
use n2n\validation\lang\ValidationMessages;

class UrlMapper extends SingleMapperAdapter {
    public function __construct(private bool $mandatory = false, private ?array $allowedSchemes = null,
			private bool $schemeRequired = true, private ?int $maxlength = null, private bool $lenient = true) {
		ArgUtils::valArray($this->allowedSchemes, 'string', true);
    }

	private function prepareValue(string $urlStr): string {
		$urlStr = StringUtils::clean($urlStr);

		if (!$this->lenient || empty($this->allowedSchemes)) {
			return $urlStr;
		}

		// parse_url detected neither scheme nor host. The input may still be a bare host
		// such as "example.com" or an IDN domain like "bücher.ch". If the leading segment
		// looks like a host, validate it as one (with IDN encoding) before falling back to
		// treating the input as a path.
		$firstSegment = preg_split('![/?#]!', ltrim($urlStr, '/'), 2)[0];
		if ($firstSegment === '' || !str_contains($firstSegment, '.')) {
			return $urlStr;
		}

		$adjustedUrlStr = current($this->allowedSchemes) . '://' . ltrim($urlStr, '/');
		if (is_string(filter_var(idn_to_ascii($adjustedUrlStr), FILTER_VALIDATE_URL))) {
			return $adjustedUrlStr;
		}
		return $urlStr;
	}

    protected function mapSingle(Bindable $bindable, BindBoundary $bindBoundary, MagicContext $magicContext): bool {
        $value = $this->readSafeValue($bindable, TypeConstraints::string(true));

		$url = null;
        if ($value !== null) {
			try {
				$url = Url::create($this->prepareValue($value), $this->lenient);
			} catch (\InvalidArgumentException $e) {
				$bindable->addError(ValidationMessages::url());
				$bindable->setDirty(true);
			}
            $bindable->setValue($url);
        }

        MapperUtils::validate([$bindable],
				$this->createValidators(),
				$bindBoundary->getBindContext(), $magicContext);

		$bindable->setValue($url);

        return true;
    }

    private function createValidators(): array {
        $validators = [];

        if ($this->mandatory) {
            $validators[] = Validators::mandatory();
        }

		$validators[] = Validators::url($this->schemeRequired, $this->allowedSchemes);

		if ($this->maxlength !== null) {
			$validators[] = Validators::maxlength($this->maxlength);
		}

        return $validators;
    }
} 