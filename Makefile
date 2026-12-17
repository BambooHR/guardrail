.PHONY: setup test units lint index analyze coverage

# Report every PHP warning, notice and deprecation on stderr (GUARDRAIL_STRICT_ERRORS turns this on inside
# Guardrail, see CommandLineRunner), and fail if anything reaches it.
STRICT_PHP = GUARDRAIL_STRICT_ERRORS=1 php -d error_reporting=-1 -d display_errors=stderr
FAIL_ON_STDERR = 2>.php-errors.log; status=$$?; cat .php-errors.log >&2; test $$status -eq 0 -a ! -s .php-errors.log

setup:
	composer install

test: units lint index analyze

units:
	cd tests
	./vendor/bin/phpunit --configuration ./tests/phpunit.xml
	cd ..

lint:
	./vendor/bin/phpcs --standard=./.phpcs.xml src/ -s

index:
	$(STRICT_PHP) src/bin/guardrail.php -i -j self.json $(FAIL_ON_STDERR)

analyze:
	$(STRICT_PHP) src/bin/guardrail.php -a -j self.json $(FAIL_ON_STDERR)

coverage:
	./vendor/bin/phpunit --configuration ./tests/phpunit.xml --coverage-html ./coverage