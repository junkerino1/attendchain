$ErrorActionPreference = 'Stop'
$frontendRoot = 'C:/Users/shirl/.codex/worktrees/frontend/attendchain'
Copy-Item -LiteralPath 'C:/xampp/htdocs/attendchain/storage/session-weeks.ts' -Destination (Join-Path $frontendRoot 'src/services/sessionWeeks.ts')
$path = Join-Path $frontendRoot 'src/components/attendance/SessionBrowser.tsx'
$source = [IO.File]::ReadAllText($path).Replace("import { formatTermCode }", "import { sessionWeeks } from '../../services/sessionWeeks';`nimport { formatTermCode }")
$optionsLine = "  const [options, setOptions] = useState<Pick<Sessions, 'terms' | 'classes'>>({ terms: [], classes: [] });"
$source = $source.Replace($optionsLine, '')
$source = $source.Replace('  const scopedFilters =', $optionsLine + @'

  const relevantTerms = courseId ? options.terms.filter(t => options.classes?.some(c => c.course_id === courseId && c.academic_term_id === t.id)) : options.terms;
  const defaultTerm = relevantTerms.find(t => t.is_current) ?? relevantTerms[0];
  const termId = filters.academic_term_id ?? (!todayOnly ? defaultTerm?.id : undefined);
  const selectedTerm = options.terms.find(t => String(t.id) === String(termId));
  const weeks = sessionWeeks(selectedTerm);
  const scopedFilters =
'@)
$source = $source.Replace('...sessionDateFilters(filters, todayOnly, today),', '...sessionDateFilters(filters, todayOnly, today), academic_term_id: termId || undefined,')
$source = $source.Replace("...(key === 'academic_term_id' ? { academic_week: undefined, class_id: undefined, course_id: undefined } : {})", "...(['academic_term_id', 'academic_week'].includes(key) ? { date_from: undefined, date_to: undefined } : {}), ...(key === 'academic_term_id' ? { academic_week: undefined, class_id: undefined, course_id: undefined } : {})")
$source = $source.Replace('label="Academic term" value={filters.academic_term_id ?? ''''}', 'label="Academic term" value={termId ?? ''''}')
$old = '<TextField label="Academic week" type="number" min="1" max="60" disabled={!filters.academic_term_id} value={filters.academic_week ?? ''''} onChange={e => set(''academic_week'', e.target.value)} hint="Select a term first." />'
$new = '<SelectField label="Academic week" disabled={!selectedTerm} value={filters.academic_week ?? ''''} onChange={e => set(''academic_week'', e.target.value)} hint={selectedTerm ? undefined : ''Select a term first.''}><option value="">All weeks</option>{weeks.map(week => <option key={week.week} value={week.week}>Week {week.week} ({week.from} to {week.to})</option>)}</SelectField>'
if (!$source.Contains($old)) { throw 'Academic week control was not found.' }
$source = $source.Replace($old, $new).Replace('c.academic_term_id === Number(filters.academic_term_id)', 'c.academic_term_id === Number(termId)').Replace('!filters.academic_term_id ||', '!termId ||')
[IO.File]::WriteAllText($path, $source, [Text.UTF8Encoding]::new($false))
$path = Join-Path $frontendRoot 'src/components/attendance/AttendanceActionDialog.tsx'
$source = [IO.File]::ReadAllText($path).Replace('Verify only after reviewing the actual evidence. Official totals require the entire finalised roster to be Verified.', 'Verify only after reviewing the actual evidence. Official totals require an ended, finalised roster with every student resolved and verified.')
[IO.File]::WriteAllText($path, $source, [Text.UTF8Encoding]::new($false))
