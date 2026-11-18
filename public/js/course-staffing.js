/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */
'use strict';

let savingStaff = false;

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.staffAction) {
        return;
    }
    event.preventDefault();
    if (savingStaff) {
        return;
    }

    const card = form.closest('[data-offering], [data-eligibility-editor]');
    const tokenInput = document.querySelector('#staff-token');
    const token = tokenInput.value.trim();
    const action = form.dataset.staffAction;
    const fields = new FormData(form);
    const endpoint = new URL(form.action);
    if (!token) {
        showStaffNotice(card, 'Enter your staffing API token before saving.', true);
        tokenInput.focus();
        return;
    }
    // Send the token only to this app, in the authorization header.
    if (endpoint.origin !== location.origin) {
        showStaffNotice(card, 'The staffing endpoint must be on the same site as this page.', true);
        return;
    }

    const courseId = fields.get('course_id');
    const listEligibility = action === 'eligibility' && event.submitter?.hasAttribute('data-list-eligibility');
    let payload;
    if (listEligibility) {
        endpoint.searchParams.set('tutor', form.querySelector('[name="tutor_id"]').selectedOptions[0].dataset.tutorNumber);
    } else if (action === 'eligibility') {
        if (!courseId) {
            showStaffNotice(card, 'Select a course to assign.', true);
            return;
        }
        payload = {
            tutor_number: form.querySelector('[name="tutor_id"]').selectedOptions[0].dataset.tutorNumber,
            eligible_courses: [form.querySelector('[name="course_id"]').selectedOptions[0].dataset.courseCode],
        };
    } else if (action === 'manual') {
        payload = { class_id: Number(fields.get('class_id')), tutor_id: Number(fields.get('tutor_id')) };
    } else {
        const lecturer = fields.get('lecturer');
        payload = {
            offering_code: fields.get('offering_code'),
            lecturer: lecturer ? Number(lecturer) : null,
            tutors: fields.getAll('tutors[]').map(Number),
        };
    }

    const buttons = document.querySelectorAll('[data-staff-action] button[type="submit"]');
    savingStaff = true;
    buttons.forEach((button) => { button.disabled = true; });
    showStaffNotice(card, 'Saving…');
    try {
        const response = await fetch(endpoint, {
            method: listEligibility ? 'GET' : 'POST',
            redirect: 'error',
            headers: {
                Accept: 'application/json',
                Authorization: 'Bearer ' + token,
                ...(payload ? { 'Content-Type': 'application/json' } : {}),
            },
            body: payload ? JSON.stringify(payload) : undefined,
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const validation = Object.values(result.data?.errors ?? result.errors ?? {}).flat().join(' ');
            showStaffNotice(card, validation || result.message || 'The request could not be saved.', true);
            return;
        }

        if (listEligibility) {
            const courses = result.data?.tutors?.[0]?.eligible_courses ?? [];
            showStaffNotice(card, courses.length ? courses.map((course) => course.code + ' · ' + course.name).join('; ') : 'No eligible courses.');
            return;
        }

        const message = action === 'eligibility' ? 'Course assigned to this tutor.' : 'Assignment saved.';
        // Refresh only the affected cards so the current term and token stay on the page.
        try {
            const updated = await refreshStaffCards(card, courseId);
            showStaffNotice(updated, message);
        } catch {
            showStaffNotice(card, message + ' Refresh the page to see the latest assignments.');
        }
    } catch {
        showStaffNotice(card, 'The request could not be confirmed. Check the assignments before retrying.', true);
    } finally {
        savingStaff = false;
        buttons.forEach((button) => { button.disabled = false; });
    }
});

function showStaffNotice(card, message, isError = false) {
    const notice = card.querySelector('.notice');
    notice.textContent = message;
    notice.classList.toggle('error', isError);
    if (isError || message !== 'Saving…') {
        notice.focus();
    }
}

async function refreshStaffCards(card, courseId) {
    const response = await fetch(location.href, { cache: 'no-store' });
    if (!response.ok) {
        throw new Error('Could not load staffing cards.');
    }
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const freshCards = new Map(
        Array.from(page.querySelectorAll('[data-offering]'), (item) => [item.dataset.offering, item]),
    );
    const affected = Array.from(document.querySelectorAll('[data-offering]')).filter((item) =>
        item === card || (courseId !== null && item.dataset.course === courseId),
    );
    if (affected.some((item) => !freshCards.has(item.dataset.offering))) {
        throw new Error('An updated staffing card was missing.');
    }
    for (const item of affected) {
        const replacement = freshCards.get(item.dataset.offering);
        replacement.open = item.open;
        item.replaceWith(replacement);
    }

    return freshCards.get(card.dataset.offering) ?? card;
}
