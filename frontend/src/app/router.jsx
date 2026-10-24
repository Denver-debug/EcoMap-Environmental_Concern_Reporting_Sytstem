import { lazy } from 'react'
import { createBrowserRouter } from 'react-router'
import { CommunityLayout } from '../components/layout/CommunityLayout'
import { AuthLayout } from '../features/auth/AuthLayout'
import { LoginPage } from '../features/auth/LoginPage'
import { RegisterPage } from '../features/auth/RegisterPage'
import { RouteError } from './RouteError'
import { GuestOnly, HomeRedirect, RequireAuth } from './guards'

/** Lazy-load a named page export so each area ships as its own chunk. */
const page = (loader, name) => lazy(() => loader().then((module) => ({ default: module[name] })))

const CommunityDashboard = page(() => import('../features/community/CommunityDashboard'), 'CommunityDashboard')
const CommunityMapPage = page(() => import('../features/map/CommunityMapPage'), 'CommunityMapPage')
const ReportFormPage = page(() => import('../features/reports/ReportFormPage'), 'ReportFormPage')
const MyReportsPage = page(() => import('../features/reports/MyReportsPage'), 'MyReportsPage')
const ReportDetailPage = page(() => import('../features/reports/ReportDetailPage'), 'ReportDetailPage')
const MissionsPage = page(() => import('../features/gamification/MissionsPage'), 'MissionsPage')
const ChallengeDetailPage = page(() => import('../features/gamification/ChallengeDetailPage'), 'ChallengeDetailPage')
const ProfilePage = page(() => import('../features/gamification/ProfilePage'), 'ProfilePage')
const NotificationsPage = page(() => import('../features/notifications/NotificationsPage'), 'NotificationsPage')

export const router = createBrowserRouter([
  {
    errorElement: <RouteError />,
    children: [
      { index: true, element: <HomeRedirect /> },
      {
        element: <GuestOnly />,
        children: [
          {
            element: <AuthLayout />,
            children: [
              { path: 'login', element: <LoginPage /> },
              { path: 'register', element: <RegisterPage /> },
            ],
          },
        ],
      },
      {
        element: <RequireAuth />,
        children: [
          {
            path: 'app',
            element: <CommunityLayout />,
            children: [
              { index: true, element: <CommunityDashboard /> },
              { path: 'map', element: <CommunityMapPage /> },
              { path: 'report', element: <ReportFormPage /> },
              { path: 'reports', element: <MyReportsPage /> },
              { path: 'reports/:id', element: <ReportDetailPage /> },
              { path: 'missions', element: <MissionsPage /> },
              { path: 'missions/:id', element: <ChallengeDetailPage /> },
              { path: 'profile', element: <ProfilePage /> },
              { path: 'notifications', element: <NotificationsPage /> },
            ],
          },
        ],
      },
      { path: '*', element: <RouteError notFound /> },
    ],
  },
])
