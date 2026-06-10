.PHONY: install run test phar runtime executable clean

install:
	composer install

run:
	php bin/app run --config=uploader.json

test:
	composer test

phar:
	composer build:phar

runtime:
	./spc craft --debug

executable: phar
	@test -x ./spc || (echo "Missing ./spc; run the setup command from README.md" && exit 1)
	@test -f buildroot/bin/micro.sfx || (echo "Missing micro runtime; run 'make runtime'" && exit 1)
	./spc micro:combine build/app.phar --with-micro=buildroot/bin/micro.sfx --output=build/app
	chmod +x build/app

clean:
	rm -rf build buildroot downloads log source
