<?php

// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

// Rewrites Friendica class references to the tier namespaces, touching only the names themselves.
// Runs on the old tree, before the files move (move.py does the moves and namespace lines).
// Usage: php rewrite.php <repo> <map.json> <path>...
declare(strict_types=1);

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

$repo = rtrim($argv[1], '/');
require $repo . '/vendor/autoload.php';
$map   = json_decode(file_get_contents($argv[2]), true);
$known = $map + array_fill_keys(['Friendica\App', 'Friendica\DI'], null);
foreach ($known as $k => $v) {
	$known[$k] = $v ?? $k;
}
$lowerKnown = [];
foreach ($known as $k => $v) {
	$lowerKnown[strtolower($k)] = $k;
}

$parser = (new ParserFactory())->createForHostVersion();
$stats  = ['files' => 0, 'names' => 0, 'docs' => 0, 'imports' => 0, 'fq' => 0];
$report = [];

function nsOf(string $fq): string
{
	$p = strrpos($fq, '\\');
	return $p === false ? '' : substr($fq, 0, $p);
}
function shortOf(string $fq): string
{
	$p = strrpos($fq, '\\');
	return $p === false ? $fq : substr($fq, $p + 1);
}

final class FileRewriter extends NodeVisitorAbstract
{
	public string $oldNs = '';
	public ?string $newNs = null;
	/** @var array<string, array{fq: string, isClass: bool, newFq: string}> lowercase alias => import */
	public array $imports = [];
	public array $edits = [];
	public array $classNames = [];
	public int $lastUseEnd = -1;
	public int $nsEnd = -1;
	public array $names = [];

	public function __construct(private array $known, private array $lowerKnown)
	{
	}

	public function enterNode(Node $node)
	{
		if ($node instanceof Node\Stmt\Namespace_) {
			$this->oldNs = $node->name ? $node->name->toString() : '';
			$this->nsEnd = $node->name ? $node->name->getEndFilePos() : -1;
		} elseif ($node instanceof Node\Stmt\Use_ && $node->type === Node\Stmt\Use_::TYPE_NORMAL) {
			$this->lastUseEnd = max($this->lastUseEnd, $node->getEndFilePos());
			foreach ($node->uses as $use) {
				$fq      = $use->name->toString();
				$isClass = isset($this->lowerKnown[strtolower($fq)]);
				$cls     = $isClass ? $this->lowerKnown[strtolower($fq)] : $fq;
				$newFq   = $isClass ? $this->known[$cls] : $fq;
				$alias   = $use->getAlias()->toString();
				$this->imports[strtolower($alias)] = ['fq' => $cls, 'isClass' => $isClass, 'newFq' => $newFq, 'alias' => $alias, 'explicit' => $use->alias !== null, 'start' => $use->name->getStartFilePos(), 'end' => $use->name->getEndFilePos()];
				if ($isClass && $newFq !== $cls) {
					$text = $newFq;
					if ($use->alias === null && shortOf($newFq) !== shortOf($cls)) {
						$text .= ' as ' . shortOf($cls);
					}
					$this->edits[] = [$use->name->getStartFilePos(), $use->name->getEndFilePos(), $text];
				}
			}
		} elseif ($node instanceof Node\Stmt\ClassLike && $node->name !== null) {
			$fq = ($this->oldNs !== '' ? $this->oldNs . '\\' : '') . $node->name->toString();
			$this->classNames[] = strtolower($node->name->toString());
			if ($this->newNs === null && isset($this->known[$fq])) {
				$this->newNs = nsOf($this->known[$fq]);
			}
		} elseif ($node instanceof Node\Name) {
			$parent = $node->getAttribute('parent');
			if ($parent instanceof Node\UseItem || $parent instanceof Node\Stmt\Use_ || $parent instanceof Node\Stmt\GroupUse || $parent instanceof Node\Stmt\Namespace_) {
				return null;
			}
			$resolved = $node->getAttribute('resolvedName');
			if (!$resolved instanceof Node\Name) {
				return null;
			}
			$this->names[] = $node;
		}
		return null;
	}
}

$paths = array_slice($argv, 3);
$files = [];
foreach ($paths as $p) {
	$full = $repo . '/' . $p;
	if (is_file($full)) {
		$files[] = $full;
		continue;
	}
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS));
	foreach ($it as $f) {
		if ($f->getExtension() === 'php' && !str_contains($f->getPathname(), '/frameworks/')) {
			$files[] = $f->getPathname();
		}
	}
}

foreach ($files as $file) {
	$code = file_get_contents($file);
	try {
		$ast = $parser->parse($code);
	} catch (Throwable $e) {
		$report[] = "parse error: $file: " . $e->getMessage();
		continue;
	}
	$v = new FileRewriter($known, $lowerKnown);
	$t = new NodeTraverser();
	$t->addVisitor(new ParentConnectingVisitor());
	$t->addVisitor(new NameResolver(null, ['replaceNodes' => false]));
	$t->addVisitor($v);
	$t->traverse($ast);

	$newNs     = $v->newNs ?? $v->oldNs;
	$moved     = $newNs !== $v->oldNs;
	$addImport = [];
	$edits     = $v->edits;

	// A namespace import (use Friendica\Module;) whose relative names all move under one new prefix: rewrite the use line only.
	$uniform = [];
	$cands   = [];
	foreach ($v->names as $node) {
		if ($node instanceof Node\Name\FullyQualified || count($node->getParts()) < 2) {
			continue;
		}
		$first = strtolower($node->getFirst());
		$imp   = $v->imports[$first] ?? null;
		if ($imp === null || $imp['isClass'] || !str_starts_with($imp['fq'], 'Friendica\\')) {
			continue;
		}
		$resolved = $node->getAttribute('resolvedName')->toString();
		$rest     = implode('\\', array_slice($node->getParts(), 1));
		$newFq    = $known[$resolved] ?? null;
		$cands[$first][] = ($newFq !== null && str_ends_with($newFq, '\\' . $rest)) ? substr($newFq, 0, -strlen($rest) - 1) : null;
	}
	foreach ($cands as $alias => $list) {
		$list = array_unique($list, SORT_REGULAR);
		if (count($list) === 1 && $list[0] !== null) {
			$imp = $v->imports[$alias];
			$uniform[$alias] = true;
			if ($list[0] !== $imp['fq']) {
				$text = $list[0];
				if (!$imp['explicit'] && shortOf($list[0]) !== $imp['alias']) {
					$text .= ' as ' . $imp['alias'];
				}
				$edits[] = [$imp['start'], $imp['end'], $text];
			}
		}
	}

	// Short names already taken in the rewritten file: imports, the own class, earlier decisions.
	$claimed = [];
	foreach ($v->imports as $alias => $imp) {
		$claimed[$alias] = $imp['newFq'];
	}
	foreach ($v->classNames as $cn) {
		$claimed[$cn] = ($newNs !== '' ? $newNs . '\\' : '') . $cn;
	}

	// Decides how a reference to $oldFq is written in the rewritten file.
	$target = function (string $oldFq) use (&$addImport, &$claimed, $v, $newNs, &$stats): string {
		$newFq = $GLOBALS['known'][$oldFq];
		if ($v->oldNs === '' && $v->lastUseEnd < 0) {
			return '\\' . $newFq; // Global code without use statements: no safe place for an import.
		}
		$short = shortOf($newFq);
		$key   = strtolower($short);
		if (isset($claimed[$key]) && strtolower($claimed[$key]) !== strtolower($newFq)) {
			$stats['fq']++;
			return '\\' . $newFq;
		}
		if (!isset($claimed[$key])) {
			$claimed[$key] = $newFq;
			if (nsOf($newFq) !== $newNs) {
				$addImport[$key] = $newFq;
			}
		}
		return $short;
	};

	// Names that $target decides, see the loop below.
	$targetOf = function (Node\Name $node) use ($v, $known, $moved, $uniform): ?string {
		$resolved = $node->getAttribute('resolvedName')->toString();
		if (!isset($known[$resolved]) || $node instanceof Node\Name\FullyQualified) {
			return null;
		}
		$first = strtolower($node->getFirst());
		$imp   = $v->imports[$first] ?? null;
		if ($imp !== null && (($imp['isClass'] && count($node->getParts()) === 1) || isset($uniform[$first]))) {
			return null;
		}
		if ($known[$resolved] === $resolved && !$moved) {
			return null;
		}
		return $resolved;
	};

	// Claim the short names in a stable order, so the result doesn't depend on which reference comes first:
	// classes of the own namespace first (an unqualified name resolves to them), then by new name.
	$pending = [];
	foreach ($v->names as $node) {
		if (($resolved = $targetOf($node)) !== null) {
			$pending[$resolved] = [nsOf($known[$resolved]) !== $newNs, $known[$resolved]];
		}
	}
	uasort($pending, fn ($a, $b) => $a <=> $b);
	foreach (array_keys($pending) as $resolved) {
		$target($resolved);
	}

	foreach ($v->names as $node) {
		$resolved = $node->getAttribute('resolvedName')->toString();
		if (!isset($known[$resolved])) {
			continue;
		}
		if ($node instanceof Node\Name\FullyQualified) {
			if ($known[$resolved] !== $resolved) {
				$edits[] = [$node->getStartFilePos(), $node->getEndFilePos(), '\\' . $known[$resolved]];
				$stats['names']++;
			}
			continue;
		}
		$first = strtolower($node->getFirst());
		$imp   = $v->imports[$first] ?? null;
		if ($imp !== null && (($imp['isClass'] && count($node->getParts()) === 1) || isset($uniform[$first]))) {
			continue; // The use line carries the rename.
		}
		if ($known[$resolved] === $resolved && !$moved) {
			continue;
		}
		if ($imp === null && count($node->getParts()) === 1 && !$moved && $known[$resolved] === $resolved) {
			continue;
		}
		$text = $target($resolved);
		if ($text !== $node->toString()) {
			$edits[] = [$node->getStartFilePos(), $node->getEndFilePos(), $text];
			$stats['names']++;
		}
	}

	// Class names in doc comments.
	foreach ($parser->getTokens() as $tok) {
		if ($tok->id !== T_DOC_COMMENT) {
			continue;
		}
		$text = $tok->text;
		// Only the type right after a tag, so prose words never turn into imports.
		$new  = preg_replace_callback('/(@[a-zA-Z-]+\s+)(\S+)/', fn ($t) => $t[1] . preg_replace_callback('/(?<![\w\\\\$-])(\\\\?[A-Z][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*)(?![\w\\\\])/', function ($m) use ($v, $known, $moved, $target, $uniform, &$stats) {
			$name = $m[1];
			if ($name[0] === '\\') {
				$fq = substr($name, 1);
				if (isset($known[$fq]) && $known[$fq] !== $fq) {
					$stats['docs']++;
					return '\\' . $known[$fq];
				}
				return $name;
			}
			$parts = explode('\\', $name);
			$imp   = $v->imports[strtolower($parts[0])] ?? null;
			if ($imp !== null) {
				if (($imp['isClass'] && count($parts) === 1) || isset($uniform[strtolower($parts[0])])) {
					return $name;
				}
				$fq = $imp['fq'] . (count($parts) > 1 ? '\\' . implode('\\', array_slice($parts, 1)) : '');
			} else {
				$fq = ($v->oldNs !== '' ? $v->oldNs . '\\' : '') . $name;
			}
			if (!isset($known[$fq]) || ($known[$fq] === $fq && !$moved) || ($imp === null && count($parts) === 1 && $known[$fq] === $fq && !$moved)) {
				return $name;
			}
			$out = $target($fq);
			if ($out !== $name) {
				$stats['docs']++;
			}
			return $out;
		}, $t[2]), $text);
		if ($new !== $text) {
			$edits[] = [$tok->pos, $tok->pos + strlen($text) - 1, $new];
		}
	}

	if (!$edits && !$addImport) {
		continue;
	}

	// New imports go after the last use statement, or after the namespace line.
	if ($addImport) {
		ksort($addImport);
		$lines = '';
		foreach ($addImport as $fq) {
			$lines .= "\nuse " . $fq . ';';
			$stats['imports']++;
		}
		if ($v->lastUseEnd >= 0) {
			$edits[] = [$v->lastUseEnd + 1, $v->lastUseEnd, $lines];
		} elseif ($v->nsEnd >= 0) {
			$semi    = strpos($code, ';', $v->nsEnd);
			$edits[] = [$semi + 1, $semi, "\n" . $lines];
		} else {
			$report[] = "no place for imports: $file";
		}
	}

	usort($edits, fn ($a, $b) => $b[0] <=> $a[0]);
	$prev = PHP_INT_MAX;
	foreach ($edits as [$start, $end, $text]) {
		if ($end >= $prev) {
			$report[] = "overlapping edit skipped: $file@$start";
			continue;
		}
		$code = substr($code, 0, $start) . $text . substr($code, $end + 1);
		$prev = $start;
	}
	file_put_contents($file, $code);
	$stats['files']++;
}

echo json_encode($stats), "\n";
foreach ($report as $r) {
	echo $r, "\n";
}
