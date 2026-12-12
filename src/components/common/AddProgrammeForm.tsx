import React, { useEffect, useMemo, useState } from 'react';
import { Alert, Button, Checkbox, Input, Tag, Typography } from 'antd';
import { DeleteOutlined, DownOutlined, PlusOutlined, SearchOutlined } from '@ant-design/icons';
import { LoadingIndicator } from './LoadingIndicator';
import { useAuth } from '../../context/AuthContext';
import { api } from '../../services/api';
import type { FacultyCourse } from '../../services/courses';
import type { CreateProgrammeLevelInput } from '../../services/programmes';

interface YearDraft {
  year: number;
  semesters: { semester: number; course_codes: string[] }[];
}

const courseTitle = (value: string) =>
  value === value.toUpperCase()
    ? value.toLowerCase().replace(/\b[a-z]/g, (letter) => letter.toUpperCase())
    : value;

interface AddProgrammeFormProps {
  formId?: string;
  onCreated: (code: string, message: string) => void;
  onCancel: () => void;
  onSavingChange?: (saving: boolean) => void;
  showFooter?: boolean;
}

export const AddProgrammeForm: React.FC<AddProgrammeFormProps> = ({
  formId = 'add-programme-form',
  onCreated,
  onCancel,
  onSavingChange,
  showFooter = true,
}) => {
  const { user } = useAuth();
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [years, setYears] = useState<YearDraft[]>([
    { year: 1, semesters: [{ semester: 1, course_codes: [] }] },
  ]);
  const [expanded, setExpanded] = useState<Record<string, boolean>>({ '1-1': true });
  const [courseSearch, setCourseSearch] = useState('');
  const [courses, setCourses] = useState<FacultyCourse[]>([]);
  const [loadingCourses, setLoadingCourses] = useState(true);
  const [coursesError, setCoursesError] = useState<string | null>(null);
  const [retryCourses, setRetryCourses] = useState(0);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    onSavingChange?.(saving);
  }, [saving, onSavingChange]);

  useEffect(() => {
    const controller = new AbortController();
    setLoadingCourses(true);
    setCoursesError(null);
    api
      .getFacultyCourses(controller.signal)
      .then((result) => {
        if (!controller.signal.aborted) {
          setCourses([...result].sort((a, b) => a.code.localeCompare(b.code)));
        }
      })
      .catch((err) => {
        if (!controller.signal.aborted) {
          setCoursesError(err instanceof Error ? err.message : 'Could not load faculty courses.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoadingCourses(false);
      });
    return () => controller.abort();
  }, [user?.email, user?.faculty, retryCourses]);

  const assignedByCourse = useMemo(() => {
    const map = new Map<string, { year: number; semester: number; key: string }>();
    for (const yearItem of years) {
      for (const semItem of yearItem.semesters) {
        const key = `${yearItem.year}-${semItem.semester}`;
        for (const courseCode of semItem.course_codes) {
          map.set(courseCode, { year: yearItem.year, semester: semItem.semester, key });
        }
      }
    }
    return map;
  }, [years]);

  const filteredCourses = useMemo(() => {
    const query = courseSearch.trim().toLowerCase();
    if (!query) return courses;
    return courses.filter((course) => `${course.code} ${course.name}`.toLowerCase().includes(query));
  }, [courses, courseSearch]);

  const totalLevels = years.reduce((sum, y) => sum + y.semesters.length, 0);
  const totalSelectedCourses = assignedByCourse.size;

  const addYear = () => {
    const nextYear = years.length + 1;
    setYears((prev) => [...prev, { year: nextYear, semesters: [{ semester: 1, course_codes: [] }] }]);
    setExpanded((prev) => ({ ...prev, [`${nextYear}-1`]: true }));
    setError(null);
  };

  const removeYear = (yearIndex: number) => {
    if (years.length <= 1) return;
    setYears((prev) =>
      prev
        .filter((_, index) => index !== yearIndex)
        .map((item, index) => ({ ...item, year: index + 1 })),
    );
    setError(null);
  };

  const addSemester = (yearIndex: number) => {
    const targetYear = years[yearIndex];
    if (!targetYear) return;
    const nextSem = targetYear.semesters.length + 1;
    setYears((prev) =>
      prev.map((item, index) =>
        index === yearIndex
          ? { ...item, semesters: [...item.semesters, { semester: nextSem, course_codes: [] }] }
          : item,
      ),
    );
    setExpanded((prev) => ({ ...prev, [`${targetYear.year}-${nextSem}`]: true }));
    setError(null);
  };

  const removeSemester = (yearIndex: number, semIndex: number) => {
    const targetYear = years[yearIndex];
    if (!targetYear || targetYear.semesters.length <= 1) return;
    setYears((prev) =>
      prev.map((item, index) =>
        index === yearIndex
          ? {
              ...item,
              semesters: item.semesters
                .filter((_, sIdx) => sIdx !== semIndex)
                .map((sem, sIdx) => ({ ...sem, semester: sIdx + 1 })),
            }
          : item,
      ),
    );
    setError(null);
  };

  const toggleCourse = (yearIndex: number, semIndex: number, courseCode: string) => {
    const targetYear = years[yearIndex];
    const targetSem = targetYear?.semesters[semIndex];
    if (!targetYear || !targetSem) return;

    const currentKey = `${targetYear.year}-${targetSem.semester}`;
    const owner = assignedByCourse.get(courseCode);
    if (owner && owner.key !== currentKey) return;

    setYears((prev) =>
      prev.map((item, yIdx) =>
        yIdx === yearIndex
          ? {
              ...item,
              semesters: item.semesters.map((sem, sIdx) => {
                if (sIdx !== semIndex) return sem;
                const exists = sem.course_codes.includes(courseCode);
                return {
                  ...sem,
                  course_codes: exists
                    ? sem.course_codes.filter((value) => value !== courseCode)
                    : [...sem.course_codes, courseCode],
                };
              }),
            }
          : item,
      ),
    );
    setError(null);
  };

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (saving) return;
    setSaving(true);
    setError(null);
    const academic_levels: CreateProgrammeLevelInput[] = years.flatMap((yearItem) =>
      yearItem.semesters.map((semItem) => ({
        year: yearItem.year,
        semester: semItem.semester,
        course_codes: semItem.course_codes,
      })),
    );
    try {
      const cleanCode = code.trim().toUpperCase();
      const message = await api.createProgramme({
        code: cleanCode,
        name,
        faculty_code: user?.faculty ?? '',
        academic_levels,
      });
      onCreated(cleanCode, message);
    } catch (err) {
      setError(
        err instanceof TypeError
          ? 'Could not connect to create the programme. Please try again.'
          : err instanceof Error
            ? err.message
            : 'Could not create the programme. Please try again.',
      );
    } finally {
      setSaving(false);
    }
  };

  return (
    <form id={formId} onSubmit={submit} className="space-y-5">
      <div className="space-y-4">
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label htmlFor="programme-code" className="block text-[13px] font-medium text-ink mb-1.5">
              Programme code <span className="text-attention">*</span>
            </label>
            <Input
              id="programme-code"
              aria-label="Programme code"
              placeholder="RSD"
              size="large"
              className="font-mono"
              value={code}
              required
              disabled={saving}
              onChange={(event) => {
                setError(null);
                setCode(event.target.value.toUpperCase());
              }}
            />
          </div>
          <div>
            <label htmlFor="programme-faculty" className="block text-[13px] font-medium text-ink mb-1.5">
              Faculty code <span className="text-attention">*</span>
            </label>
            <Input
              id="programme-faculty"
              aria-label="Faculty code"
              size="large"
              className="font-mono"
              value={user?.faculty ?? ''}
              readOnly
              disabled={saving}
            />
          </div>
        </div>

        <div>
          <label htmlFor="programme-name" className="block text-[13px] font-medium text-ink mb-1.5">
            Programme name <span className="text-attention">*</span>
          </label>
          <Input
            id="programme-name"
            aria-label="Programme name"
            placeholder="Degree In Software System Development"
            size="large"
            value={name}
            required
            disabled={saving}
            onChange={(event) => {
              setError(null);
              setName(event.target.value);
            }}
          />
        </div>
      </div>

      <div className="border-t border-line pt-4 space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <Typography.Text strong className="block !text-[14px]">
              Years &amp; courses
            </Typography.Text>
            <Typography.Text type="secondary" className="!text-[12px] tabular-nums">
              {years.length} {years.length === 1 ? 'year' : 'years'} · {totalLevels}{' '}
              {totalLevels === 1 ? 'semester' : 'semesters'} · {totalSelectedCourses}{' '}
              {totalSelectedCourses === 1 ? 'course' : 'courses'} picked
            </Typography.Text>
          </div>
          <Button icon={<PlusOutlined aria-hidden="true" />} onClick={addYear} disabled={saving}>
            Add year
          </Button>
        </div>

        {courses.length > 5 && (
          <Input
            allowClear
            prefix={<SearchOutlined className="text-ink-3" />}
            aria-label="Filter courses"
            placeholder="Filter checklist by course code or name"
            value={courseSearch}
            onChange={(event) => setCourseSearch(event.target.value)}
            disabled={saving}
          />
        )}

        {loadingCourses ? (
          <LoadingIndicator compact label="Loading faculty courses…" />
        ) : coursesError ? (
          <Alert
            type="error"
            showIcon
            title="Could not load courses"
            description={coursesError}
            action={<Button onClick={() => setRetryCourses((v) => v + 1)}>Retry</Button>}
          />
        ) : (
          <div className="space-y-4">
            {years.map((yearItem, yIdx) => (
              <div
                key={yearItem.year}
                className="rounded-lg border border-line-strong bg-surface-2/50 p-3.5 sm:p-4 space-y-3"
              >
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <Typography.Text strong className="!text-[14px]">
                    Year {yearItem.year}
                  </Typography.Text>
                  <div className="flex items-center gap-2">
                    <Button
                      size="small"
                      icon={<PlusOutlined aria-hidden="true" />}
                      onClick={() => addSemester(yIdx)}
                      disabled={saving}
                    >
                      Add semester
                    </Button>
                    {years.length > 1 && (
                      <Button
                        size="small"
                        type="text"
                        danger
                        icon={<DeleteOutlined />}
                        aria-label={`Remove Year ${yearItem.year}`}
                        onClick={() => removeYear(yIdx)}
                        disabled={saving}
                      >
                        Remove year
                      </Button>
                    )}
                  </div>
                </div>

                <div className="space-y-2.5">
                  {yearItem.semesters.map((semItem, sIdx) => {
                    const semKey = `${yearItem.year}-${semItem.semester}`;
                    const isOpen = Boolean(expanded[semKey]);
                    const levelCode = code.trim()
                      ? `${code.trim().toUpperCase()}${yearItem.year}S${semItem.semester}`
                      : `Y${yearItem.year}S${semItem.semester}`;

                    return (
                      <div key={semKey} className="rounded-lg border border-line bg-surface overflow-hidden">
                        <div className="flex items-center justify-between gap-2 px-3.5 py-2.5 bg-surface-2/40">
                          <button
                            type="button"
                            aria-expanded={isOpen}
                            onClick={() => setExpanded((prev) => ({ ...prev, [semKey]: !prev[semKey] }))}
                            className="flex items-center gap-2 min-w-0 flex-1 text-left cursor-pointer bg-transparent border-0 p-0"
                          >
                            <DownOutlined
                              className={`text-[12px] text-ink-3 shrink-0 transition-transform duration-150 ${isOpen ? 'rotate-180' : ''}`}
                              aria-hidden
                            />
                            <span className="font-medium text-[13px] text-ink">
                              Semester {semItem.semester}
                            </span>
                            <Tag variant="outlined" color="blue" className="font-mono !m-0">
                              {levelCode}
                            </Tag>
                            <Tag variant="outlined" className="tabular-nums !m-0">
                              {semItem.course_codes.length}{' '}
                              {semItem.course_codes.length === 1 ? 'course' : 'courses'}
                            </Tag>
                          </button>

                          {yearItem.semesters.length > 1 && (
                            <Button
                              size="small"
                              type="text"
                              danger
                              aria-label={`Remove Year ${yearItem.year} Semester ${semItem.semester}`}
                              icon={<DeleteOutlined />}
                              onClick={() => removeSemester(yIdx, sIdx)}
                              disabled={saving}
                            />
                          )}
                        </div>

                        {isOpen && (
                          <div className="p-3 border-t border-line max-h-52 overflow-y-auto space-y-1.5">
                            {filteredCourses.length === 0 ? (
                              <Typography.Text type="secondary" className="block text-center py-3 !text-[13px]">
                                {courses.length ? 'No matching courses.' : 'No courses available in this faculty.'}
                              </Typography.Text>
                            ) : (
                              filteredCourses.map((course) => {
                                const isSelected = semItem.course_codes.includes(course.code);
                                const owner = assignedByCourse.get(course.code);
                                const takenElsewhere = Boolean(owner && owner.key !== semKey);

                                return (
                                  <label
                                    key={course.code}
                                    className={`flex items-center justify-between gap-3 rounded-lg border px-3 py-2 transition-colors ${
                                      takenElsewhere
                                        ? 'border-line bg-surface-2/60 opacity-55 cursor-not-allowed'
                                        : isSelected
                                          ? 'border-brand bg-brand-tint/30 cursor-pointer'
                                          : 'border-line hover:bg-surface-2 cursor-pointer'
                                    }`}
                                  >
                                    <span className="flex items-start gap-2.5 min-w-0">
                                      <Checkbox
                                        checked={isSelected}
                                        disabled={saving || takenElsewhere}
                                        onChange={() => toggleCourse(yIdx, sIdx, course.code)}
                                        className="mt-0.5 shrink-0"
                                      />
                                      <span className="min-w-0">
                                        <span className="font-mono font-medium text-[13px] text-ink mr-2">
                                          {course.code}
                                        </span>
                                        <span className="text-[13px] text-ink-2">
                                          {courseTitle(course.name)}
                                        </span>
                                      </span>
                                    </span>
                                    {takenElsewhere && owner && (
                                      <Tag variant="outlined" style={{ margin: 0 }} className="font-mono shrink-0">
                                        Picked in Y{owner.year}S{owner.semester}
                                      </Tag>
                                    )}
                                  </label>
                                );
                              })
                            )}
                          </div>
                        )}
                      </div>
                    );
                  })}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {error && (
        <Alert type="error" showIcon role="alert" title={error} />
      )}

      {showFooter && (
        <div className="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-line pt-4 [&>*]:w-full sm:[&>*]:w-auto">
          <Button disabled={saving} onClick={onCancel}>
            Cancel
          </Button>
          <Button
            type="primary"
            htmlType="submit"
            loading={saving}
            disabled={saving || loadingCourses || Boolean(coursesError) || !user?.faculty}
          >
            Create programme
          </Button>
        </div>
      )}
    </form>
  );
};
