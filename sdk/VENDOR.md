# Vendored PHP library

`src/`, `scripts/`, `tests/`, `composer.json`, `composer.lock`, `LICENSE`,
`phpstan-baseline.neon` and `phpunit.xml.dist` come from `sdk/php` in dagger/dagger
at `v1.0.0`, commit `fdc58037bbb4d5e647b2b3ef180355209be00e0e`.

Local changes to the vendored files:

- `src/Attribute/ListOfType.php` also targets properties. `DaggerField` already
  reads it from a property, and instantiating it there fails without this target.
- `src/Attribute/Doc.php` also targets properties, for the same reason.
- `src/Codegen/CodeWriter.php` creates its target directory and fails when a write
  fails. The upstream tree commits `generated/`, so it never needs either.
- `src/Codegen/CodeWriter.php`, `src/Codegen/Codegen.php`,
  `src/Codegen/Introspection/NewCodegenVisitor.php` and `src/Command/CodegenCommand.php`
  partition the schema by `@sourceMap(module:)`. Without `--client`, it generates what
  no module contributes. `--client <module>` generates what the module contributes into
  `generated/Clients/<Name>/`, in namespace `Dagger\Clients\<Name>`, and refuses a
  module that adds fields to a type other than `Query`, or a type whose class name
  PHP reserves.
- `src/Client/AbstractClient.php` gains `serve(address, pin)`, which sends
  `serveModule` once per address and pin in a session, and again after a failure. `src/Codegen/Introspection/NewCodegenVisitor.php`, `src/Codegen/Codegen.php`
  and `src/Command/CodegenCommand.php` generate a client's `Query` fields as static
  methods of `Dagger\Clients\<Name>\Client`, which serve the target given by
  `--address` and `--pin` on the shared `Dagger::getClientInstance()`.
- `tests/Unit/Service/Serialisation/SerialiserTest.php` uses `Id`. `ContainerId`
  exists upstream only as a stale committed class, which a regenerated client lacks.
- `src/ValueObject/DaggerFunction.php` reads `#[Generate]`, `#[Up]` and `#[Agent]`
  into `withGenerator`, `withUp` and `withAgent`, beside `withCheck`. It accepts a
  check with a required `Workspace`, which the engine supplies. It validates checks,
  generators and up functions through one rule beside the agent's own, and builds
  constructors and methods through one call.
  `src/Exception/RegistrationError/Invalid.php` has one factory per kind of mistake
  instead of one per role, and `tests/Unit/ValueObject/DaggerFunctionTest.php` runs
  the shared rule over a provider of roles and tests the agent's own.
- `src/ValueObject/DaggerFunction.php` refuses a check that does not return void:
  the engine refuses one in a module whose engine version is from `v1.0.0-0`, as
  the version of every module this SDK generates is (dagger/dagger
  v1.0.0-beta.27, `validateObjectFunction`). Its test fixture,
  `tests/Unit/Fixture/DaggerObjectWithDaggerFunctions.php`, drops its check that
  returns a `Container`.
- `src/ValueObject/DaggerObject.php` gains `isInterface()` and
  `src/ValueObject/Type.php` gains `isDaggerInterface()`, with which `src/Module/`
  takes a module interface, a PHP interface with `#[DaggerObject]`, as an argument.
- `src/functions.php` defines `core()` in place of `dag()`, which moves to
  `src/dag.php` as a deprecated alias of `core()`. It requires `src/dag.php` when the
  file is there, and disables the PSR-1 side-effects sniff that this `require_once`
  beside a function trips.
- `composer.json` autoloads the `DaggerModule` namespace of the test fixtures for
  development.
- `src/Client/QueryBuilder.php` and `src/Client/AbstractInputObject.php` write each
  string argument, also in a list or an input object, as a JSON string literal. The
  GraphQL client writes a string with a newline as a raw block string, and the
  engine rejects a control character such as ESC in it.
- `src/ValueObject/Argument.php`, `src/ValueObject/DaggerField.php`,
  `src/ValueObject/DaggerFunction.php`, `src/ValueObject/DaggerObject.php` and
  `src/ValueObject/DaggerEnumCase.php` read `#[Deprecated]`. `Argument.php` refuses it
  on a required argument, and `DaggerObject.php` and
  `src/ValueObject/DaggerEnum.php` on an interface or an enum, through two factories of
  `src/Exception/RegistrationError/Invalid.php`. Their tests in `tests/Unit/ValueObject/`
  cover it.
- `src/Attribute/DefaultAddress.php`, which upstream lacks, gives a `Container`
  argument the image address the engine loads it from when the caller omits it.
  `src/ValueObject/Argument.php` counts it as a default and refuses it when blank,
  on another type or beside `DefaultPath`, through three factories added to
  `src/Exception/RegistrationError/Invalid.php`.
  `tests/Unit/ValueObject/ArgumentTest.php` and
  `tests/Unit/Fixture/DaggerObjectWithDaggerFunctions.php` cover it.
- `src/ValueObject/DaggerFunction.php` reads `#[Cache]` into `cachePolicy` and
  refuses any other than `never`, `session` or a duration of at least `1s` in whole
  hours, minutes and seconds, a subset of what Go's `time.ParseDuration` reads.
  `src/Exception/RegistrationError/Invalid.php` reports it with `cachePolicy()`, and
  `tests/Unit/ValueObject/DaggerFunctionTest.php` tests both.
- `src/ValueObject/DaggerObject.php`, `src/ValueObject/DaggerField.php` and
  `src/ValueObject/DaggerFunction.php` read the collection attributes into
  `collection`, `collectionKeys`, `collectionDelta` and `collectionGet`.
  `DaggerField` also takes a property marked `#[Keys]` or `#[Delta]` for a field.
  `DaggerObject` refuses a collection that the engine refuses or that does not
  use the trait `CollectionBase`, a marker on the wrong member, and `#[Get]`
  without `#[DaggerFunction]`. `DaggerFunction` lets a check
  require a collection, which the engine supplies. `src/ValueObject/Type.php`
  gains `isCollection()`. `src/Exception/RegistrationError/Invalid.php` and
  `MissingAttribute.php` have one factory per mistake, and
  `tests/Unit/ValueObject/DaggerFunctionTest.php` expects the check's new rule.
- `src/Command/EntrypointCommand.php`, which no console registers, and its only
  helpers `src/Service/FindsSrcDirectory.php` and `src/Service/DecodesValue.php`
  are removed with their tests: `bin/dagger-module` runs modules. The comments of
  `tests/Unit/Fixture/EnumHolder.php` and
  `tests/Unit/Service/Serialisation/EnumHandlerTest.php` name `ValueCodec` in its place.

Files this repository adds, which have no counterpart in dagger/dagger:

- `src/Module/`, `bin/dagger-module`, `tests/Unit/Module/`, `tests/Unit/Client/`,
  `tests/Unit/Codegen/CodegenTest.php`, `tests/Unit/Codegen/Fixture/` and this file.
- `src/Attribute/Generate.php`, `src/Attribute/Up.php` and `src/Attribute/Agent.php`,
  the role attributes beside upstream's `Check`, which
  `src/Module/DangEntrypointRenderer.php` registers with `withGenerator`, `withUp`
  and `withAgent`.
- `src/dag.php`, the deprecated `dag()`.
- `src/Attribute/Deprecated.php`, with its fixtures
  `tests/Unit/Unsupported/DeprecatedEnum.php` and
  `tests/Unit/Unsupported/DeprecatedInterface.php`.
- `src/Attribute/Cache.php`, which `src/Module/DangEntrypointRenderer.php` registers
  with `withCachePolicy`.
- `src/Attribute/Collection.php`, `Keys.php`, `Get.php` and `Delta.php`, which
  `src/Module/DangEntrypointRenderer.php` registers with `withCollection` and the
  `withCollection*` member calls. The trait `src/Module/CollectionBase.php` keeps, in the
  state of a collection, the hidden base the engine sent with it.
  `src/Module/Description.php` refuses a check that requires a collection which never
  encloses its object. `dagger/dagger` `1.0.0` on Packagist has none of them.

`.gitignore` replaces the upstream one: it ignores `vendor/`, `generated/` and `.cache/`,
not the upstream tree's tooling files.

`phpcs.xml.dist` replaces the upstream `phpcs.xml`: it also checks `tests/Unit/Module/`,
skips `generated/`, and exempts `src/Module/DangEntrypointRenderer.php` and its test
from the line length.

`phpstan.dist.neon` differs from the upstream file: it also analyses `tests/Unit/Module/`,
and ignores that no constructor sets the property of the trait `CollectionBase`.
The baseline holds the two errors that upstream records in `src/Client/`. Apart
from `serve` and the escaping of string arguments, `src/Client/` is unchanged from
upstream.

`generated/` is not committed. `Mod` generates it for each module from the schema
of `PhpSDK.targetEngineVersion`, and the e2e module generates it for the unit
tests.
