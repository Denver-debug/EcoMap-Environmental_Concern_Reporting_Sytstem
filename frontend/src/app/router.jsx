import { lazy } from 'react'
import { createBrowserRouter, matchRoutes, Navigate } from 'react-router'
import { CommunityLayout } from '../components/layout/CommunityLayout'
import { StaffLayout } from '../components/layout/StaffLayout'
import { AuthLayout } from '../features/auth/AuthLayout'
import { ForgotPasswordPage } from '../features/auth/ForgotPasswordPage'
import { LoginPage } from '../features/auth/LoginPage'
import { RegisterPage } from '../features/auth/RegisterPage'
import { RouteError } from './RouteError'
import { GuestOnly, HomeRoute, RequireAbility, RequireAuth, RequireCompleteProfile, RequireTwoFactor } from './guards'

/**
 * Lazy-load a named page export so each area ships as its own chunk.
 * `preload()` starts the download early; React reuses the same module.
 */
const page = (loader, name) => {
  const Page = lazy(() => loader().then((module) => ({ default: module[name] })))
  Page.preload = loader
  return Page
}

const LandingPage = page(() => import('../features/landing/LandingPage'), 'LandingPage')

const CommunityDashboard = page(() => import('../features/community/CommunityDashboard'), 'CommunityDashboard')
const CommunityMapPage = page(() => import('../features/map/CommunityMapPage'), 'CommunityMapPage')
const ReportFormPage = page(() => import('../features/reports/ReportFormPage'), 'ReportFormPage')
const MyReportsPage = page(() => import('../features/reports/MyReportsPage'), 'MyReportsPage')
const ReportDetailPage = page(() => import('../features/reports/ReportDetailPage'), 'ReportDetailPage')
const MissionsPage = page(() => import('../features/gamification/MissionsPage'), 'MissionsPage')
const ChallengeDetailPage = page(() => import('../features/gamification/ChallengeDetailPage'), 'ChallengeDetailPage')
const EventsPage = page(() => import('../features/events/EventsPage'), 'EventsPage')
const EventDetailPage = page(() => import('../features/events/EventDetailPage'), 'EventDetailPage')
const RewardsPage = page(() => import('../features/rewards/RewardsPage'), 'RewardsPage')
const GalleryPage = page(() => import('../features/gallery/GalleryPage'), 'GalleryPage')
const GalleryPostPage = page(() => import('../features/gallery/GalleryPostPage'), 'GalleryPostPage')
const GalleryPostFormPage = page(() => import('../features/gallery/GalleryPostForm'), 'GalleryPostFormPage')
const MenroGalleryPostPage = page(() => import('../features/gallery/GalleryPostForm'), 'MenroGalleryPostPage')
const GalleryModerationPage = page(() => import('../features/menro/GalleryModerationPage'), 'GalleryModerationPage')
const BarangaysPage = page(() => import('../features/barangays/BarangaysPage'), 'BarangaysPage')
const BarangayPage = page(() => import('../features/barangays/BarangayPage'), 'BarangayPage')
const ProfilePage = page(() => import('../features/gamification/ProfilePage'), 'ProfilePage')
const PetPage = page(() => import('../features/pets/PetPage'), 'PetPage')
const NotificationsPage = page(() => import('../features/notifications/NotificationsPage'), 'NotificationsPage')
const AccountPage = page(() => import('../features/auth/AccountPage'), 'AccountPage')
const VerifyEmailPage = page(() => import('../features/auth/VerifyEmailPage'), 'VerifyEmailPage')
const CompleteProfilePage = page(() => import('../features/auth/CompleteProfilePage'), 'CompleteProfilePage')
const TwoFactorChallengePage = page(() => import('../features/auth/TwoFactorChallengePage'), 'TwoFactorChallengePage')
const TwoFactorSetupPage = page(() => import('../features/auth/TwoFactorSetupPage'), 'TwoFactorSetupPage')
const AcceptInvitationPage = page(() => import('../features/auth/AcceptInvitationPage'), 'AcceptInvitationPage')
const ConfirmEmailChangePage = page(() => import('../features/auth/ConfirmEmailChangePage'), 'ConfirmEmailChangePage')

const MenroOverviewPage = page(() => import('../features/menro/MenroOverviewPage'), 'MenroOverviewPage')
const NavigationPage = page(() => import('../features/menro/NavigationPage'), 'NavigationPage')
const ConcernListPage = page(() => import('../features/menro/ConcernListPage'), 'ConcernListPage')
const ConcernWorkspacePage = page(() => import('../features/menro/ConcernWorkspacePage'), 'ConcernWorkspacePage')
const MunicipalityPage = page(() => import('../features/menro/MunicipalityPage'), 'MunicipalityPage')
const ParticipationPage = page(() => import('../features/menro/ParticipationPage'), 'ParticipationPage')
const AnalyticsPage = page(() => import('../features/analytics/AnalyticsPage'), 'AnalyticsPage')

const ChallengeManageListPage = page(() => import('../features/challenges/ChallengeManageListPage'), 'ChallengeManageListPage')
const ChallengeFormPage = page(() => import('../features/challenges/ChallengeFormPage'), 'ChallengeFormPage')
const ChallengeManageDetailPage = page(() => import('../features/challenges/ChallengeManageDetailPage'), 'ChallengeManageDetailPage')

const RewardManagePage = page(() => import('../features/rewards/RewardManagePage'), 'RewardManagePage')

const EventManageListPage = page(() => import('../features/events/EventManageListPage'), 'EventManageListPage')
const EventFormPage = page(() => import('../features/events/EventFormPage'), 'EventFormPage')
const EventManageDetailPage = page(() => import('../features/events/EventManageDetailPage'), 'EventManageDetailPage')

const AdminOverviewPage = page(() => import('../features/admin/AdminOverviewPage'), 'AdminOverviewPage')
const MunicipalitiesPage = page(() => import('../features/admin/MunicipalitiesPage'), 'MunicipalitiesPage')
const MunicipalityFormPage = page(() => import('../features/admin/MunicipalityFormPage'), 'MunicipalityFormPage')
const UsersPage = page(() => import('../features/admin/UsersPage'), 'UsersPage')
const CatalogPage = page(() => import('../features/admin/CatalogPage'), 'CatalogPage')
const PointsPage = page(() => import('../features/admin/PointsPage'), 'PointsPage')
const AuditLogPage = page(() => import('../features/admin/AuditLogPage'), 'AuditLogPage')
const SettingsPage = page(() => import('../features/admin/settings/SettingsPage'), 'SettingsPage')
const DistrictOverviewPage = page(() => import('../features/admin/DistrictOverviewPage'), 'DistrictOverviewPage')

/** Challenge management routes, shared by the MENRO and admin areas. */
const challengeRoutes = (basePath) => [
  { path: 'challenges', element: <ChallengeManageListPage basePath={basePath} /> },
  { path: 'challenges/new', element: <ChallengeFormPage basePath={basePath} /> },
  { path: 'challenges/:id', element: <ChallengeManageDetailPage basePath={basePath} /> },
  { path: 'challenges/:id/edit', element: <ChallengeFormPage basePath={basePath} /> },
]

/**
 * Eco event routes, shared by the MENRO and admin areas. MENRO staff open
 * events to check residents in; planning needs manage_events.
 */
const eventRoutes = (basePath) => [
  { path: 'events', element: <EventManageListPage basePath={basePath} /> },
  { path: 'events/:id', element: <EventManageDetailPage basePath={basePath} /> },
  {
    element: <RequireAbility ability="manage_events" />,
    children: [
      { path: 'events/new', element: <EventFormPage basePath={basePath} /> },
      { path: 'events/:id/edit', element: <EventFormPage basePath={basePath} /> },
    ],
  },
]

/** Gallery review, shared by the MENRO and admin areas. */
const galleryRoutes = (basePath) => [
  { path: 'gallery', element: <GalleryModerationPage basePath={basePath} /> },
  { path: 'gallery/new', element: <MenroGalleryPostPage basePath={basePath} /> },
]

const routes = [
  {
    errorElement: <RouteError />,
    children: [
      { index: true, element: <HomeRoute landing={<LandingPage />} /> },
      {
        element: <GuestOnly />,
        children: [
          {
            element: <AuthLayout />,
            children: [
              { path: 'login', element: <LoginPage /> },
              { path: 'register', element: <RegisterPage /> },
              { path: 'forgot-password', element: <ForgotPasswordPage /> },
              // After the password (or Google) when the account uses two-factor.
              { path: 'two-factor-challenge', element: <TwoFactorChallengePage /> },
            ],
          },
        ],
      },
      // Emailed links: they work whether or not this browser is signed in.
      {
        element: <AuthLayout />,
        children: [
          // Resets now use an emailed code, entered on the forgot password page.
          { path: 'reset-password', element: <Navigate to="/forgot-password" replace /> },
          { path: 'verify-email/:id/:hash', element: <VerifyEmailPage /> },
          { path: 'confirm-email-change/:id/:hash', element: <ConfirmEmailChangePage /> },
          { path: 'accept-invitation/:id/:hash', element: <AcceptInvitationPage /> },
        ],
      },
      {
        element: <RequireAuth />,
        children: [
          {
            element: <AuthLayout />,
            children: [
              { path: 'welcome', element: <CompleteProfilePage /> },
              { path: 'setup-two-factor', element: <TwoFactorSetupPage /> },
            ],
          },
          {
            path: 'app',
            element: <RequireCompleteProfile />,
            children: [
              {
                element: <CommunityLayout />,
                children: [
                  { index: true, element: <CommunityDashboard /> },
                  { path: 'map', element: <CommunityMapPage /> },
                  { path: 'report', element: <ReportFormPage /> },
                  { path: 'reports', element: <MyReportsPage /> },
                  { path: 'reports/:id', element: <ReportDetailPage /> },
                  { path: 'missions', element: <MissionsPage /> },
                  { path: 'missions/:id', element: <ChallengeDetailPage /> },
                  { path: 'events', element: <EventsPage /> },
                  { path: 'events/:id', element: <EventDetailPage /> },
                  { path: 'rewards', element: <RewardsPage /> },
                  { path: 'gallery', element: <GalleryPage /> },
                  { path: 'gallery/new', element: <GalleryPostFormPage /> },
                  { path: 'gallery/:id', element: <GalleryPostPage /> },
                  { path: 'barangays', element: <BarangaysPage /> },
                  { path: 'barangays/:id', element: <BarangayPage /> },
                  { path: 'profile', element: <ProfilePage /> },
                  { path: 'pet', element: <PetPage /> },
                  { path: 'notifications', element: <NotificationsPage /> },
                ],
              },
            ],
          },
          // Staff areas: two-factor first when the server requires it.
          {
            element: <RequireTwoFactor />,
            children: [
              {
                path: 'menro',
                element: <RequireAbility ability="access_menro" />,
                children: [
                  {
                    element: <StaffLayout area="menro" />,
                    children: [
                      { index: true, element: <MenroOverviewPage /> },
                      { path: 'concerns', element: <ConcernListPage key="all" preset="all" /> },
                      { path: 'concerns/:id', element: <ConcernWorkspacePage /> },
                      { path: 'concerns/:id/navigate', element: <NavigationPage /> },
                      { path: 'response', element: <ConcernListPage key="response" preset="response" /> },
                      { path: 'notifications', element: <NotificationsPage /> },
                      { path: 'account', element: <AccountPage /> },
                      ...eventRoutes('/menro/events'),
                      { path: 'rewards', element: <RewardManagePage /> },
                      ...galleryRoutes('/menro/gallery'),
                      {
                        element: <RequireAbility ability="view_analytics" />,
                        children: [{ path: 'analytics', element: <AnalyticsPage />, handle: { fullBleed: true } }],
                      },
                      {
                        element: <RequireAbility ability="manage_office" />,
                        children: [
                          { path: 'verification', element: <ConcernListPage key="verification" preset="verification" /> },
                          { path: 'municipality', element: <MunicipalityPage /> },
                          { path: 'participation', element: <ParticipationPage /> },
                        ],
                      },
                      {
                        element: <RequireAbility ability="manage_challenges" />,
                        children: challengeRoutes('/menro/challenges'),
                      },
                    ],
                  },
                ],
              },
              {
                path: 'admin',
                element: <RequireAbility ability="manage_platform" />,
                children: [
                  {
                    element: <StaffLayout area="admin" />,
                    children: [
                      { index: true, element: <AdminOverviewPage /> },
                      { path: 'municipalities', element: <MunicipalitiesPage /> },
                      { path: 'municipalities/new', element: <MunicipalityFormPage key="new" /> },
                      { path: 'municipalities/:id', element: <MunicipalityFormPage key="edit" /> },
                      { path: 'users', element: <UsersPage /> },
                      { path: 'catalog', element: <CatalogPage /> },
                      { path: 'points', element: <PointsPage /> },
                      { path: 'district', element: <DistrictOverviewPage title="Municipality comparison" /> },
                      { path: 'audit', element: <AuditLogPage /> },
                      { path: 'settings', element: <SettingsPage /> },
                      { path: 'notifications', element: <NotificationsPage /> },
                      { path: 'account', element: <AccountPage /> },
                      ...challengeRoutes('/admin/challenges'),
                      ...eventRoutes('/admin/events'),
                      { path: 'rewards', element: <RewardManagePage /> },
                      ...galleryRoutes('/admin/gallery'),
                    ],
                  },
                ],
              },
              {
                path: 'district',
                element: <RequireAbility ability="view_district" />,
                children: [
                  {
                    element: <StaffLayout area="district" />,
                    children: [
                      { index: true, element: <DistrictOverviewPage /> },
                      { path: 'analytics', element: <AnalyticsPage />, handle: { fullBleed: true } },
                      { path: 'notifications', element: <NotificationsPage /> },
                      { path: 'account', element: <AccountPage /> },
                    ],
                  },
                ],
              },
            ],
          },
        ],
      },
      { path: '*', element: <RouteError notFound /> },
    ],
  },
]

/**
 * Start downloading the page for the current URL right away, alongside the
 * session check, instead of after the route guards render it.
 */
function preloadCurrentPage() {
  const element = matchRoutes(routes, window.location)?.at(-1)?.route.element
  const pageElement = element?.type?.preload ? element : element?.props?.landing
  pageElement?.type?.preload?.()
}

preloadCurrentPage()

export const router = createBrowserRouter(routes)
