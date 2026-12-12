import React from 'react';
import { Routes, Route, Navigate } from 'react-router-dom';
import { useAuth } from './context/AuthContext';
import { ROLE_HOME } from './config/navigation';
import { RequireAuth } from './components/auth/RequireAuth';

import { api } from './services/api';
import { ServicesPage } from './pages/ServicesPage';
import { LiveAuditPage } from './pages/admin/LiveAuditPage';
import { AuditAiForensicsPage } from './pages/admin/AuditAiForensicsPage';
import { UsersManagementPage } from './pages/admin/UsersManagementPage';
import { AdminParentLinksPage } from './pages/admin/AdminParentLinksPage';
import { AccountPage } from './pages/AccountPage';
import { ParentInvitationPage } from './pages/ParentInvitationPage';
import { LinkedParentsPage } from './pages/student/LinkedParentsPage';
import { PortalOverview } from './pages/PortalOverview';
import { NotFoundPage } from './pages/errors/NotFoundPage';
import { ServerErrorPage } from './pages/errors/ServerErrorPage';

// Auth
import { LoginPage } from './pages/auth/LoginPage';

// Admin Pages
import { AdminDashboard } from './pages/admin/AdminDashboard';
import { AdminRiskPage } from './pages/admin/AdminRiskPage';
import { LeavesPage } from './pages/admin/LeavesPage';
import { AdminReplacementsPage } from './pages/admin/AdminReplacementsPage';
import { TutorEligibilityPage } from './pages/admin/TutorEligibilityPage';
import { CourseDetailsPage } from './pages/admin/CourseDetailsPage';
import { CreateAcademicLevelPage } from './pages/admin/CreateAcademicLevelPage';
import { CreateProgrammePage } from './pages/admin/CreateProgrammePage';
import { ProgrammeDetailsPage } from './pages/admin/ProgrammeDetailsPage';
import { AcademicLevelStudentsPage } from './pages/admin/AcademicLevelStudentsPage';
import { ProgrammePage } from './pages/admin/ProgrammePage';
import { CoursesPage } from './pages/admin/CoursesPage';
import { CreateCoursePage } from './pages/admin/CreateCoursePage';
import { VenuesPage } from './pages/admin/VenuesPage';
import { VenueActionPage } from './pages/admin/VenueActionPage';
import { TimetablePage } from './pages/admin/TimetablePage';
import { TimetableDetailsPage } from './pages/admin/TimetableDetailsPage';
import { CreateTimetableSlotPage } from './pages/admin/CreateTimetableSlotPage';
import { GenerateTimetablePage } from './pages/admin/GenerateTimetablePage';
import { AttendanceReportPage } from './pages/admin/AttendanceReportPage';
import { AdminClassAttendancePage } from './pages/admin/AdminClassAttendancePage';
import { AdminTutorAttendancePage } from './pages/admin/AdminTutorAttendancePage';
import { BlockchainAuditPage } from './pages/admin/BlockchainAuditPage';
import { BlockchainTxDetailPage } from './pages/admin/BlockchainTxDetailPage';

// Tutor Pages
import { TutorDashboard } from './pages/tutor/TutorDashboard';
import { TutorAttendancePage } from './pages/tutor/TutorAttendancePage';
import { TutorRosterPage } from './pages/tutor/TutorRosterPage';
import { TutorTimetablePage } from './pages/tutor/TutorTimetablePage';
import { TutorReplacementPage } from './pages/tutor/TutorReplacementPage';
import { TutorNewReplacementPage } from './pages/tutor/TutorNewReplacementPage';
import { TutorAnalyticsPage } from './pages/tutor/TutorAnalyticsPage';
import { TutorClassAnalyticsPage } from './pages/tutor/TutorClassAnalyticsPage';
import { TutorAtRiskPage } from './pages/tutor/TutorAtRiskPage';
import { TutorPreferencesPage } from './pages/tutor/TutorPreferencesPage';

// Student Pages
import { StudentDashboard } from './pages/student/StudentDashboard';
import { StudentCheckInPage } from './pages/student/StudentCheckInPage';
import { StudentAttendancePage } from './pages/student/StudentAttendancePage';
import { StudentAnalyticsPage } from './pages/student/StudentAnalyticsPage';
import { StudentReceiptsPage } from './pages/student/StudentReceiptsPage';
import { StudentTimetablePage } from './pages/student/StudentTimetablePage';
import { StudentLeavePage } from './pages/student/StudentLeavePage';
import { StudentNewLeavePage } from './pages/student/StudentNewLeavePage';
import { StudentParentLinkPage } from './pages/student/StudentParentLinkPage';
import { StudentParentInvitePage } from './pages/student/StudentParentInvitePage';

// Parent Pages
import { ParentDashboard } from './pages/parent/ParentDashboard';
import { ParentAttendancePage } from './pages/parent/ParentAttendancePage';
import { ParentTimetablePage } from './pages/parent/ParentTimetablePage';
import { ParentAlertsPage } from './pages/parent/ParentAlertsPage';
import { TutorContactPage } from './pages/TutorContactPage';

// Shared Pages
import { AnalyticsPage } from './pages/analytics/AnalyticsPage';
import { AnalyticsDepartmentsPage } from './pages/analytics/AnalyticsDepartmentsPage';
import { AnalyticsTimeBandsPage } from './pages/analytics/AnalyticsTimeBandsPage';
import { AnalyticsWatchlistPage } from './pages/analytics/AnalyticsWatchlistPage';
import { NotificationsPage } from './pages/notifications/NotificationsPage';
import { NotificationDetailPage } from './pages/notifications/NotificationDetailPage';

const RootRedirect: React.FC = () => {
  const { user } = useAuth();
  if (!user) return <Navigate to="/login" replace />;
  return <Navigate to={ROLE_HOME[user.role]} replace />;
};

const live = api.isExternalBackendEnabled();
const guard = (node: React.ReactNode) => <RequireAuth>{node}</RequireAuth>;

export const App: React.FC = () => {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/" element={<RootRedirect />} />

      <Route path="/services" element={guard(<ServicesPage />)} />
      <Route path="/account" element={guard(<AccountPage />)} />
      <Route path="/parent/link" element={guard(<ParentInvitationPage accept />)} />

      {/* Admin Portal */}
      <Route path="/admin" element={guard(<AdminDashboard />)} />
      <Route path="/admin/risk" element={guard(<AdminRiskPage />)} />
      <Route path="/admin/approvals" element={guard(<LeavesPage />)} />
      <Route path="/admin/approvals/replacements" element={guard(<AdminReplacementsPage />)} />
      <Route path="/admin/programmes/new" element={guard(<CreateProgrammePage />)} />
      <Route path="/admin/programmes/:programmeCode/academic-level/new" element={guard(<CreateAcademicLevelPage />)} />
      <Route path="/admin/programmes/:programmeCode" element={guard(<ProgrammeDetailsPage />)} />
      <Route path="/admin/programmes/:programmeCode/levels/:academicLevel" element={guard(<AcademicLevelStudentsPage />)} />
      <Route path="/admin/programmes" element={guard(<ProgrammePage />)} />
      <Route path="/admin/courses" element={guard(<CoursesPage />)} />
      <Route path="/admin/tutors" element={guard(<TutorEligibilityPage />)} />
      <Route path="/admin/courses/tutors" element={<Navigate to="/admin/tutors" replace />} />
      <Route path="/admin/courses/:courseCode" element={guard(<CourseDetailsPage />)} />
      <Route path="/admin/courses/new" element={guard(<CreateCoursePage />)} />
      <Route path="/admin/venues" element={guard(<VenuesPage />)} />
      <Route path="/admin/venues/new" element={guard(<VenueActionPage create />)} />
      <Route path="/admin/venues/:venueId/edit" element={guard(<VenueActionPage />)} />
      <Route path="/admin/venues/:venueId/closure" element={guard(<VenueActionPage closure />)} />
      <Route path="/admin/courses/venues" element={<Navigate to="/admin/venues" replace />} />
      <Route path="/admin/timetable" element={guard(<TimetablePage />)} />
      <Route path="/admin/timetable/:timetableId" element={guard(<TimetableDetailsPage />)} />
      <Route path="/admin/timetable/new" element={guard(live ? <GenerateTimetablePage /> : <CreateTimetableSlotPage />)} />
      <Route path="/admin/attendance" element={guard(<AttendanceReportPage />)} />
      <Route path="/admin/attendance/classes" element={guard(<AdminClassAttendancePage />)} />
      <Route path="/admin/attendance/tutors" element={guard(<AdminTutorAttendancePage />)} />
      <Route path="/admin/ledger" element={guard(live ? <LiveAuditPage /> : <BlockchainAuditPage />)} />
      <Route path="/admin/ledger/ai" element={guard(<AuditAiForensicsPage />)} />
      <Route path="/admin/ledger/:id" element={guard(live ? <LiveAuditPage /> : <BlockchainTxDetailPage />)} />
      <Route path="/admin/users" element={guard(<UsersManagementPage />)} />
      <Route path="/admin/users/parent-links" element={guard(<AdminParentLinksPage />)} />

      {/* Legacy Admin redirects */}
      <Route path="/admin/leaves" element={<Navigate to="/admin/approvals" replace />} />
      <Route path="/admin/attendance/report" element={<Navigate to="/admin/attendance" replace />} />
      <Route path="/admin/audit" element={<Navigate to="/admin/ledger" replace />} />

      {/* Tutor Portal */}
      <Route path="/tutor" element={guard(live ? <PortalOverview /> : <TutorDashboard />)} />
      <Route path="/tutor/session" element={guard(<TutorAttendancePage />)} />
      <Route path="/tutor/session/roster" element={guard(<TutorRosterPage />)} />
      <Route path="/tutor/timetable" element={guard(<TutorTimetablePage />)} />
      <Route path="/tutor/replacements" element={guard(<TutorReplacementPage />)} />
      <Route path="/tutor/messages" element={guard(<TutorContactPage role="tutor" />)} />
      <Route path="/tutor/replacements/new" element={guard(<TutorNewReplacementPage />)} />
      <Route path="/tutor/preferences" element={guard(<TutorPreferencesPage />)} />
      <Route path="/tutor/analytics" element={guard(<TutorAnalyticsPage />)} />
      <Route path="/tutor/analytics/classes" element={guard(<TutorClassAnalyticsPage />)} />
      <Route path="/tutor/analytics/at-risk" element={guard(<TutorAtRiskPage />)} />

      {/* Legacy Tutor redirects */}
      <Route path="/tutor/attendance" element={<Navigate to="/tutor/session" replace />} />
      <Route path="/tutor/replacement" element={<Navigate to="/tutor/replacements" replace />} />

      {/* Student Portal */}
      <Route path="/student" element={guard(live ? <PortalOverview /> : <StudentDashboard />)} />
      <Route path="/student/check-in" element={guard(<StudentCheckInPage />)} />
      <Route path="/student/attendance" element={guard(<StudentAttendancePage />)} />
      <Route path="/student/attendance/trends" element={guard(<StudentAnalyticsPage />)} />
      <Route path="/student/attendance/receipts" element={guard(<StudentReceiptsPage />)} />
      <Route path="/student/timetable" element={guard(<StudentTimetablePage />)} />
      <Route path="/student/contact" element={guard(<TutorContactPage role="student" />)} />
      <Route path="/student/leave" element={guard(<StudentLeavePage />)} />
      <Route path="/student/leave/new" element={guard(<StudentNewLeavePage />)} />
      <Route path="/student/parent" element={guard(live ? <LinkedParentsPage /> : <StudentParentLinkPage />)} />
      <Route path="/student/parent/invite" element={guard(live ? <ParentInvitationPage /> : <StudentParentInvitePage />)} />

      {/* Legacy Student redirects */}
      <Route path="/student/parent-link" element={<Navigate to="/student/parent" replace />} />
      <Route path="/student/analytics" element={<Navigate to="/student/attendance/trends" replace />} />

      {/* Parent Portal */}
      <Route path="/parent" element={guard(<ParentDashboard />)} />
      <Route path="/parent/attendance" element={guard(<ParentAttendancePage />)} />
      <Route path="/parent/timetable" element={guard(<ParentTimetablePage />)} />
      <Route path="/parent/alerts" element={guard(<ParentAlertsPage />)} />
      <Route path="/parent/dashboard" element={<Navigate to="/parent" replace />} />

      {/* Shared Features */}
      <Route path="/analytics" element={guard(<AnalyticsPage />)} />
      <Route path="/analytics/departments" element={guard(<AnalyticsDepartmentsPage />)} />
      <Route path="/analytics/time-bands" element={guard(<AnalyticsTimeBandsPage />)} />
      <Route path="/analytics/watchlist" element={guard(<AnalyticsWatchlistPage />)} />
      <Route path="/notifications" element={guard(<NotificationsPage />)} />
      <Route path="/notifications/:notificationId" element={guard(<NotificationDetailPage />)} />

      {/* Dedicated Error Pages */}
      <Route path="/404" element={<NotFoundPage />} />
      <Route path="/500" element={<ServerErrorPage statusCode={500} />} />
      <Route path="/503" element={<ServerErrorPage statusCode={503} />} />
      <Route path="/error" element={<ServerErrorPage />} />

      {/* Catch-all 404 */}
      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  );
};
