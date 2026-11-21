import {
  Award,
  Bell,
  CalendarDays,
  ChartColumn,
  CirclePlus,
  ClipboardCheck,
  ClipboardList,
  Globe,
  Images,
  Landmark,
  Leaf,
  Lock,
  Map as MapIcon,
  Menu,
  PartyPopper,
  ScrollText,
  Sparkles,
  SlidersHorizontal,
  UserRound,
  Users,
  Wrench,
} from 'lucide-react'

/*
 * Each step points at an element marked with data-tour="...". Steps whose
 * element is not on screen (a phone layout, a feature that is off, a
 * section the user may not open) are left out when the walkthrough starts.
 */

const tour = (name) => `[data-tour="${name}"]`

// The staff sidebar sits on the left, so its cards open beside it.
const SIDEBAR = ['right', 'bottom', 'top']

const notifications = (body) => ({ target: tour('notifications'), icon: Bell, title: 'Notifications', body })

const account = {
  target: tour('account'),
  icon: UserRound,
  title: 'Your account',
  body: 'Open this menu for your account settings, other areas you can use, and to sign out. You can replay this walkthrough from here at any time.',
}

const staffMenu = {
  target: tour('staff-menu'),
  icon: Menu,
  title: 'Navigation',
  body: 'Open this menu to move between the sections of the workspace.',
}

function community({ branding }) {
  return [
    {
      icon: Leaf,
      title: `Welcome to ${branding.name}`,
      body: 'Take a one-minute tour to see how you can report environmental concerns and take part in your community.',
    },
    {
      target: tour('report'),
      icon: CirclePlus,
      title: 'Report a concern',
      body: 'Spotted illegal dumping, open burning, or a blocked drain? Pin the spot on the map, add a photo, and send it to your MENRO office.',
    },
    {
      target: tour('map'),
      icon: MapIcon,
      title: 'Explore the map',
      body: 'See concerns reported around your municipality and the areas with the most activity.',
    },
    {
      target: tour('my-reports'),
      icon: ClipboardList,
      title: 'Follow your reports',
      body: 'Track each report from review to resolution, and see what MENRO did about it.',
    },
    {
      target: tour('missions'),
      icon: Sparkles,
      title: 'Missions',
      body: 'Join challenges, earn EcoPoints and badges, and see how you rank in your community.',
    },
    {
      target: tour('events'),
      icon: CalendarDays,
      title: 'Eco events',
      body: 'Sign up for clean-ups and tree planting, then show your ticket QR code to check in.',
    },
    {
      target: tour('gallery'),
      icon: Images,
      title: 'Gallery',
      body: 'Share photos or a video of a place you helped clean, enter photo contests, and cheer your neighbours. Approved clean-ups earn EcoPoints.',
    },
    notifications('Updates on your reports, challenges, and events appear here.'),
    account,
    {
      icon: PartyPopper,
      title: "You're all set",
      body: 'Start by reporting a concern you have seen, or explore the map to see what is happening near you.',
      done: 'Get started',
    },
  ]
}

function menro() {
  return [
    {
      icon: ClipboardList,
      title: 'Welcome to the MENRO workspace',
      body: 'A short tour of where reports from residents arrive and how your office responds to them.',
    },
    staffMenu,
    {
      target: tour('municipality'),
      icon: Lock,
      title: 'Your jurisdiction',
      body: 'You see concerns from your assigned municipality only. If you cover more than one, switch between them here.',
    },
    {
      target: tour('concerns'),
      icon: ClipboardList,
      title: 'Concern management',
      body: 'Every report from your municipality. Search and filter, open a concern to assign staff, and update its status.',
      sides: SIDEBAR,
    },
    {
      target: tour('verification'),
      icon: ClipboardCheck,
      title: 'Verification queue',
      body: 'New reports waiting for review. Verify the ones your office can act on, or decline them with a reason.',
      sides: SIDEBAR,
    },
    {
      target: tour('response'),
      icon: Wrench,
      title: 'Response & resolution',
      body: 'Concerns your team is working on. Record each response and resolve the concern with photo evidence.',
      sides: SIDEBAR,
    },
    {
      target: tour('analytics'),
      icon: ChartColumn,
      title: 'GIS & analytics',
      body: 'Hotspot maps, trends by category and barangay, and printable reports for planning.',
      sides: SIDEBAR,
    },
    {
      target: tour('events'),
      icon: CalendarDays,
      title: 'Eco events',
      body: 'Community activities, and checking residents in by scanning their ticket QR codes.',
      sides: SIDEBAR,
    },
    notifications('New reports, follow-ups from residents, and assignments appear here.'),
    account,
    {
      icon: PartyPopper,
      title: "You're ready",
      body: 'Open concern management to see what needs your attention first.',
      done: 'Get started',
    },
  ]
}

function admin() {
  return [
    {
      icon: SlidersHorizontal,
      title: 'Welcome to platform administration',
      body: 'A short tour of the tools for municipalities, accounts, and the rules that apply across the platform.',
    },
    staffMenu,
    {
      target: tour('municipalities'),
      icon: Landmark,
      title: 'Municipalities & offices',
      body: 'Onboard municipalities, set their boundaries and barangays, and set up their MENRO offices.',
      sides: SIDEBAR,
    },
    {
      target: tour('users'),
      icon: Users,
      title: 'Users & roles',
      body: 'Invite staff, assign roles and jurisdictions, and suspend accounts when needed.',
      sides: SIDEBAR,
    },
    {
      target: tour('catalog'),
      icon: Award,
      title: 'Categories & badges',
      body: 'The concern categories residents choose from, and the badges they can earn.',
      sides: SIDEBAR,
    },
    {
      target: tour('audit'),
      icon: ScrollText,
      title: 'Audit log',
      body: 'A record of important changes and who made them.',
      sides: SIDEBAR,
    },
    {
      target: tour('settings'),
      icon: SlidersHorizontal,
      title: 'System settings',
      body: 'Branding, colours, map defaults, features, and announcements for every municipality.',
      sides: SIDEBAR,
    },
    {
      target: tour('workspace'),
      icon: ClipboardList,
      title: 'MENRO workspace',
      body: 'Handle concerns yourself, in any municipality, with the same tools as MENRO offices.',
      sides: SIDEBAR,
    },
    notifications('System notices and updates for your account appear here.'),
    account,
    {
      icon: PartyPopper,
      title: "You're ready",
      body: 'Start with municipalities and offices to check which ones are onboarded.',
      done: 'Get started',
    },
  ]
}

function district() {
  return [
    {
      icon: Globe,
      title: 'Welcome to the district overview',
      body: 'A short tour of how to compare environmental concerns across the municipalities in your district.',
    },
    staffMenu,
    {
      target: tour('overview'),
      icon: Globe,
      title: 'District overview',
      body: 'Side-by-side figures for each municipality: reports received, response times, and resolutions.',
      sides: SIDEBAR,
    },
    {
      target: tour('analytics'),
      icon: ChartColumn,
      title: 'GIS & analytics',
      body: 'Hotspot maps and trends for a municipality you oversee.',
      sides: SIDEBAR,
    },
    {
      target: tour('municipality'),
      icon: Lock,
      title: 'Choose a municipality',
      body: 'Switch the municipality that analytics shows here.',
    },
    notifications('Updates for your account appear here.'),
    account,
    {
      icon: PartyPopper,
      title: "You're ready",
      body: 'Start with the district overview to see how each municipality is doing.',
      done: 'Get started',
    },
  ]
}

const AREAS = { community, menro, admin, district }

/** The walkthrough for an area of the interface: community, menro, admin, or district. */
export function walkthroughSteps(area, context) {
  return AREAS[area](context)
}
