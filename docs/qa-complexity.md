# Complexity QA

This check finds the code that is hardest to read and change, and says what to do about it.
It measures five things:

1. **Cognitive complexity** per function, as SonarSource defines it. Nesting costs more than
   sequence, so a flat list of guard clauses scores lower than the same logic nested.
2. **Cyclomatic complexity** per function, McCabe's count of independent paths: one, plus one
   per decision point. It says how many test cases full branch coverage needs, and it does not
   care about nesting, so it catches long flat condition chains cognitive complexity forgives.
3. **Parameter count** per function. Data constructors are left out: a constructor with an
   empty body whose every argument is a public promoted property is the wire shape, not a
   smell. The rule reads the constructor's shape, not its namespace.
4. **Body length** in lines.
5. **Duplicated code** across the analysed tree, ignoring whitespace and comments.

It analyses `packages/core/src` and `packages/symfony-bundle/src`.

## Commands

```bash
docker compose run --rm php composer complexity            # report only
docker compose run --rm php composer complexity:gate       # fail on regressions, part of `qa`
docker compose run --rm php composer complexity:baseline   # accept the current state
```

The report goes to standard output and to `var/reports/complexity/report.md` and `report.json`.
CI appends the Markdown to the job summary of the PHP 8.2 lane and uploads both files as the
`complexity-report` artifact.

The limits default to 15 for cognitive complexity, 10 for cyclomatic complexity (PHPMD's default
for the same metric), 5 parameters and 80 body lines. Override them per run with
`--max-cognitive`, `--max-cyclomatic`, `--max-parameters` and `--max-lines`, and the table size
with `--top`.

## The Gate Is A Ratchet

`tools/complexity-baseline.json` records every function that is over a limit today, with its
value, plus the total of duplicated lines. The gate fails when:

- a function crosses a limit and is not in the baseline,
- a function in the baseline gets worse,
- the duplicated line total rises.

It does not fail on the hotspots that already exist. After a refactoring lowers a value, run
`composer complexity:baseline` in the same pull request so the improvement cannot quietly be
undone. If an increase is deliberate, regenerate the baseline and say why in the pull request.

## Which Fixes Are Free

Every row carries a surface, and the surface decides whether a fix can break consumers:

| Surface | Meaning | Changing the signature |
|---|---|---|
| `private` | private, or protected in a final class | free |
| `internal` | `Ucp\Sdk\Internal`, bundle bridge, event listener, internal or `@internal` classes, example apps | free, outside the stable surface in [AGENTS.md](../AGENTS.md) |
| `public-api` | everything else | a BC break, caught by `composer bc-check` |

Simplifying a function body never breaks backward compatibility, whatever its surface. That is
why only the parameter table shows the surface. For a `public-api` signature, add the simpler
form next to the old one and deprecate the old one instead of changing it.

## How It Is Built

- Cognitive complexity comes from `tomasvotruba/cognitive-complexity`, used as a library rather
  than as a PHPStan rule, so it can report and rank instead of only fail.
- Cyclomatic complexity is counted in `tools/ComplexityReport.php`, because pdepend, whose `ccn2`
  PHPMD gates on, skips enum methods and anonymous classes. The decision points are pdepend's:
  `if`, `elseif`, `for`, `foreach`, `while`, `do`, `catch`, non-default `case`, the ternary
  (short form included), `&&`, `||`, `and`, `or` and `xor`. On top of that each non-default
  `match` condition counts like a `case` label, which pdepend predates. `??` does not count.
  Closures count towards the enclosing function; an anonymous class is measured on its own.
  Over the whole tree the values equal pdepend's `ccn2` wherever pdepend reports a function,
  except for `match` and bodyless methods (0 here, 1 there).
- Clone detection is in `tools/ComplexityReport.php`. It hashes windows of 70 PHP tokens and
  extends a match while consecutive windows keep matching, the method phpcpd used. Matches
  shorter than 5 lines and overlaps within one file are ignored. The maintained phpcpd fork
  needs PHP 8.4, and this repository's toolchain resolves against 8.2.
- `ComplexityReportCyclomaticTest` checks the cyclomatic count against hand-counted examples,
  not against values read back from the implementation.
