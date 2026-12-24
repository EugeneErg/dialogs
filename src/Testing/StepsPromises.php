<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use EugeneErg\Dialogs\Exceptions\DialogsExceptionInterface;
use EugeneErg\Dialogs\Internal\Records;
use EugeneErg\Dialogs\Internal\Shapes;
use EugeneErg\Dialogs\Internal\States;
use EugeneErg\Dialogs\Scenarios;

use function in_array;
use function is_array;
use function sprintf;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * The next version of an application must read the dialogs that people have begun with the previous ones. For a PHPUnit
 * test with a file that lives in the repository of the application and remembers what all the versions have stored.
 *
 * After a change run the test with DIALOGS_REMEMBER=1: it adds the new look of steps to the file, and never takes away
 * the old one. When no dialog of an old version is left, delete its lines by hand.
 */
trait StepsPromises
{
    abstract protected function scenarios(): Scenarios;

    /**
     * JSON; it is created by the first run with DIALOGS_REMEMBER=1.
     */
    abstract protected function file(): string;

    /**
     * If it fails, people stand on a step that the new version cannot read. Give the step UpgradeInterface, or say by
     * "was" which step goes on for the one that is no more.
     */
    public function testDialogsOfAllVersionsAreRead(): void
    {
        $problems = [];

        foreach ($this->remembered() as $scenario => $parts) {
            foreach ($parts as $kind => $names) {
                foreach ($names as $name => $shapes) {
                    foreach ($shapes as $shape) {
                        foreach (Shapes::samples($shape) as $data) {
                            $problem = $this->read($scenario, $kind, $name, $data);

                            if ($problem !== null) {
                                $problems[] = sprintf('%s "%s" of "%s": %s', $kind, $name, $scenario, $problem);
                            }
                        }
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($problems)));
    }

    public function testTheFileKnowsThePresentVersion(): void
    {
        $remembered = $this->remembered();
        $all = $remembered;

        foreach ($this->present() as $scenario => $parts) {
            foreach ($parts as $kind => $names) {
                foreach ($names as $name => $shape) {
                    if (!in_array($shape, $all[$scenario][$kind][$name] ?? [], true)) {
                        $all[$scenario][$kind][$name][] = $shape;
                    }
                }
            }
        }

        if ($all !== $remembered && getenv('DIALOGS_REMEMBER') === '1') {
            file_put_contents(
                $this->file(),
                json_encode($all, JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n",
            );
            $remembered = $all;
        }

        self::assertSame($all, $remembered, sprintf(
            'Steps have changed. If the test above passes, run it with DIALOGS_REMEMBER=1 and commit %s.',
            basename($this->file()),
        ));
    }

    /**
     * @param array<mixed> $data
     */
    private function read(string $scenario, string $kind, string $name, array $data): string|null
    {
        $catalog = $this->scenarios()->catalog;
        $states = new States($catalog);
        $record = ['name' => $name, 'data' => (object) $data];

        try {
            if ($kind === 'step') {
                $states->make(json_encode([['scenario' => $scenario, 'step' => $record, 'history' => []]], JSON_THROW_ON_ERROR));
            } elseif ($kind === 'result') {
                $states->makeResult(json_encode($record, JSON_THROW_ON_ERROR));
            } elseif (isset($catalog->scenarios[$scenario])) {
                Records::make($catalog->blueprints[$catalog->scenarios[$scenario]]->start, $data);
            } else {
                return 'there is no such scenario';
            }
        } catch (DialogsExceptionInterface $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * @return array<string, array<string, array<string, array<string, mixed>>>> by a scenario, a kind and a name
     */
    private function present(): array
    {
        $present = [];
        $catalog = $this->scenarios()->catalog;

        foreach ($catalog->blueprints as $blueprint) {
            $names = ['start' => [$blueprint->name => $blueprint->start], 'step' => [], 'result' => []];

            foreach (['step' => $catalog->steps, 'result' => $catalog->results] as $kind => $classes) {
                foreach ($classes as $name => $class) {
                    $isHere = in_array($class, $blueprint->targets(), true) || isset($blueprint->methods[$class]);

                    // the first name of a class is the present one
                    if ($isHere && !in_array($class, $names[$kind], true)) {
                        $names[$kind][$name] = $class;
                    }
                }
            }

            foreach ($names as $kind => $classes) {
                $present[$blueprint->name][$kind] = array_map(Shapes::of(...), $classes);
            }
        }

        return $present;
    }

    /**
     * @return array<string, array<string, array<string, list<array<mixed>>>>>
     */
    private function remembered(): array
    {
        $data = is_file($this->file())
            ? json_decode((string) file_get_contents($this->file()), true, flags: JSON_THROW_ON_ERROR)
            : [];

        /** @var array<string, array<string, array<string, list<array<mixed>>>>> */
        return is_array($data) ? $data : [];
    }
}
