import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import {
  ArrowRight,
  ChartColumn,
  ChevronDown,
  CircleCheck,
  ClipboardCheck,
  EyeOff,
  Flag,
  Leaf,
  Map as MapIcon,
  MapPin,
  Route,
  Smartphone,
  Sparkles,
  TriangleAlert,
  Trophy,
  Wrench,
} from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { Badge } from '../../components/ui/Badge'
import { AnnouncementBanner } from '../../components/layout/AnnouncementBanner'
import { AppearanceMenu } from '../../components/layout/AppearanceMenu'
import { BrandDetails, Logo } from '../../components/ui/brand'
import { Button } from '../../components/ui/Button'
import { DynamicIcon } from '../../components/ui/DynamicIcon'
import { Reveal } from '../../components/ui/Reveal'
import { Scenery } from '../../components/ui/Scenery'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { categoriesQuery, municipalitiesQuery } from '../../lib/queries'
import { HeroMap } from './HeroMap'
import { HowItWorks } from './HowItWorks'

const SECTIONS = [
  { href: '#how', label: 'How it works' },
  { href: '#features', label: 'Features' },
  { href: '#offices', label: 'For MENRO offices' },
  { href: '#faq', label: 'FAQ' },
]

/** Shown if the category list cannot be loaded; mirrors the seeded catalogue. */
const FALLBACK_CATEGORIES = [
  { slug: 'illegal-dumping', name: 'Illegal Dumping', icon: 'trash-2', description: 'Waste dumped in unauthorized places such as roadsides, vacant lots, or waterways.' },
  { slug: 'improper-waste-disposal', name: 'Improper Waste Disposal', icon: 'package-x', description: 'Unsegregated or uncollected waste, overflowing bins, or disposal against local rules.' },
  { slug: 'waste-burning', name: 'Waste Burning', icon: 'flame', description: 'Open burning of garbage, plastics, or other waste.' },
  { slug: 'water-pollution', name: 'Water Pollution', icon: 'droplets', description: 'Discharge or waste affecting rivers, creeks, canals, or drainage.' },
  { slug: 'coastal-pollution', name: 'Coastal Pollution', icon: 'waves', description: 'Waste or pollution along beaches, shorelines, and coastal waters.' },
  { slug: 'other', name: 'Other', icon: 'circle-help', description: 'Another environmental concern for MENRO review.' },
]

const CATEGORY_TONES = [
  'bg-coral-100 text-coral-600',
  'bg-sun-100 text-sun-700',
  'bg-attention-100 text-attention-600',
  'bg-water-100 text-water-600',
  'bg-lagoon-100 text-lagoon-700',
  'bg-brand-100 text-brand-700',
]

const OFFICE_FEATURES = [
  { icon: ClipboardCheck, title: 'Verification queue', text: 'Check photos and pins, then verify or reject with notes.' },
  { icon: Wrench, title: 'Assignment and field response', text: 'Assign staff, log actions, and resolve with evidence.' },
  { icon: ChartColumn, title: 'GIS and analytics', text: 'Spot hotspots and trends by barangay and category.' },
  { icon: Flag, title: 'Challenges and participation', text: 'Run missions that reward verified community reports.' },
]

/** Questions name the configured system; the EcoPoints one only shows while rewards are on. */
const faqs = (name, { gamification }) => [
  {
    question: `Is ${name} for emergencies?`,
    answer: `No. ${name} is not an emergency dispatch service. For fires, floods, or anything urgent, contact your local emergency hotlines.`,
  },
  {
    question: 'Who can see my report?',
    answer:
      'Your name and contact details are visible only to authorized MENRO personnel. Public maps never show who reported a concern, and pins on them are approximate.',
  },
  gamification && {
    question: 'How do EcoPoints work?',
    answer:
      'Points are credited once, when MENRO verifies your report. Submitting alone earns nothing, and rejected or duplicate reports do not earn points. Missions and challenges can add bonus points and badges.',
  },
  {
    question: `Does ${name} track my location?`,
    answer: 'No. Your location is read only when you tap "Use my current location" while reporting, and you can always place the pin yourself instead. Residents are never tracked, and nobody’s live location is shown on any map.',
  },
  {
    question: 'My municipality is not listed. What can I do?',
    answer: `${name} is set up one municipality at a time, together with its MENRO office. Ask your local environment office about joining.`,
  },
].filter(Boolean)

function LandingNav() {
  const { branding } = useSettings()
  const [scrolled, setScrolled] = useState(() => typeof window !== 'undefined' && window.scrollY > 8)

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 8)
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])

  return (
    <header
      className={clsx(
        'sticky top-0 z-50 transition-[background-color,box-shadow,border-color] duration-300',
        scrolled ? 'border-b border-line bg-surface/85 shadow-[var(--shadow-card)] backdrop-blur-md' : 'border-b border-transparent',
      )}
    >
      <div className="mx-auto flex h-16 max-w-6xl items-center gap-3 px-4 sm:px-6">
        <Link to="/" className="group min-w-0 rounded-lg" aria-label={`${branding.name} home`}>
          <Logo showTagline="sm" />
        </Link>
        <nav aria-label="Sections" className="ml-6 hidden flex-1 items-center gap-1 md:flex">
          {SECTIONS.map((section) => (
            <a
              key={section.href}
              href={section.href}
              className="rounded-xl px-3 py-2 text-sm font-semibold text-ink-soft transition-colors hover:bg-brand-50 hover:text-brand-700"
            >
              {section.label}
            </a>
          ))}
        </nav>
        <div className="ml-auto flex items-center gap-1 sm:gap-2">
          <AppearanceMenu />
          <Button to="/login" variant="ghost" size="sm">
            Sign in
          </Button>
          <Button to="/register" size="sm">
            <span className="sm:hidden">Join</span>
            <span className="hidden sm:inline">Join {branding.short_name}</span>
          </Button>
        </div>
      </div>
    </header>
  )
}

function Hero() {
  const { branding } = useSettings()
  return (
    <section className="relative isolate">
      <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
        <div className="absolute -top-48 -right-40 size-[36rem] animate-float-slow rounded-full bg-sun-200/50 blur-3xl" />
        <div className="absolute top-40 -left-48 size-[30rem] rounded-full bg-brand-200/50 blur-3xl" />
        <div className="absolute right-1/3 bottom-0 size-72 rounded-full bg-water-100/70 blur-3xl" />
        <div className="bg-dots absolute inset-0 [mask-image:radial-gradient(ellipse_at_center,black_20%,transparent_70%)]" />
      </div>

      <div className="mx-auto grid max-w-6xl grid-cols-1 items-center gap-14 px-4 pt-8 pb-16 sm:px-6 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] lg:pt-14 lg:pb-24">
        <div className="animate-hero-in">
          <p className="inline-flex items-center gap-2 rounded-full bg-surface/80 px-3 py-1.5 text-xs font-semibold text-brand-800 shadow-sm ring-1 ring-brand-200 backdrop-blur">
            <span className="relative flex size-2">
              <span className="absolute inline-flex size-full animate-ping rounded-full bg-brand-400 opacity-75" />
              <span className="relative inline-flex size-2 rounded-full bg-brand-500" />
            </span>
            Community reporting for MENRO offices
          </p>
          <h1 className="mt-5 text-4xl leading-[1.05] font-extrabold tracking-tight sm:text-5xl lg:text-6xl">
            Spot it. Pin it. <span className="text-gradient">Watch it get fixed.</span>
          </h1>
          <p className="mt-5 max-w-xl text-lg leading-8 whitespace-pre-line text-ink-soft">
            {branding.welcome_message ||
              'Report illegal dumping, waste burning, or polluted waters with a photo and a pin. Your Municipal Environment and Natural Resources Office verifies it, sends a team, and you follow every step until it is resolved.'}
          </p>
          <div className="mt-8 flex flex-col gap-3 sm:flex-row">
            <Button to="/register" size="lg" iconRight={ArrowRight}>
              Create your account
            </Button>
            <Button to="/login" size="lg" variant="secondary">
              Sign in
            </Button>
          </div>
          <ul className="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm font-medium text-ink-soft">
            {['Works in any phone browser', 'Private by default', 'Points only for verified reports'].map((item) => (
              <li key={item} className="inline-flex items-center gap-1.5">
                <CircleCheck aria-hidden="true" className="size-4 text-brand-600" />
                {item}
              </li>
            ))}
          </ul>
        </div>

        <HeroMap />
      </div>
    </section>
  )
}

function Municipalities() {
  const { data } = useQuery(municipalitiesQuery())
  if (!data?.length) return null

  return (
    <section aria-labelledby="serving" className="border-y border-line/80 bg-surface/70 backdrop-blur">
      <div className="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-5 sm:flex-row sm:items-center sm:gap-5 sm:px-6">
        <h2 id="serving" className="shrink-0 text-sm font-bold text-ink-soft">
          Now serving
        </h2>
        <ul className="flex flex-wrap gap-2">
          {data.map((municipality) => (
            <li
              key={municipality.id}
              className="inline-flex max-w-full items-center gap-1.5 rounded-full bg-surface px-3 py-1.5 text-sm font-semibold text-ink shadow-sm ring-1 ring-line transition-transform hover:-translate-y-0.5"
            >
              <MapPin aria-hidden="true" className="size-4 shrink-0 text-brand-600" />
              <span className="truncate">
                {municipality.name}
                {municipality.province && <span className="font-normal text-muted"> · {municipality.province.name}</span>}
              </span>
              {municipality.is_demo && <Badge tone="neutral">Demo</Badge>}
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

function SectionHeading({ eyebrow, title, text, className }) {
  return (
    <Reveal className={clsx('mx-auto max-w-2xl text-center', className)}>
      <p className="eyebrow">{eyebrow}</p>
      <h2 className="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">{title}</h2>
      {text && <p className="mt-3 text-base leading-7 text-muted sm:text-lg">{text}</p>}
    </Reveal>
  )
}

function Categories() {
  const { data, isError } = useQuery(categoriesQuery())
  const categories = data?.length ? data : isError ? FALLBACK_CATEGORIES : []

  return (
    <section aria-labelledby="categories" className="mx-auto max-w-6xl px-4 pt-16 pb-8 sm:px-6 sm:pt-20">
      <SectionHeading
        eyebrow="What you can report"
        title={<span id="categories">If it harms your surroundings, pin it.</span>}
        text="Pick the category that fits best. Your MENRO team sorts out the rest."
      />
      <ul className="mt-10 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {categories.map((category, index) => (
          <Reveal as="li" key={category.slug} delay={(index % 3) * 90}>
            <div className="card group flex h-full gap-4 p-5 transition-colors duration-200 hover:border-brand-200">
              <span
                className={clsx(
                  'inline-flex size-12 shrink-0 items-center justify-center rounded-2xl transition-transform duration-300 group-hover:scale-110 group-hover:-rotate-6',
                  CATEGORY_TONES[index % CATEGORY_TONES.length],
                )}
              >
                <DynamicIcon name={category.icon} className="size-6" />
              </span>
              <div className="min-w-0">
                <h3 className="font-bold text-ink">{category.name}</h3>
                <p className="mt-1 text-sm leading-6 text-muted">{category.description}</p>
              </div>
            </div>
          </Reveal>
        ))}
      </ul>
    </section>
  )
}

/** Reveal wrapper (grid cell) around a card, so hover transitions never replace the entrance transition. */
function FeatureCard({ icon: Icon, title, text, wide = false, className, iconClassName, children, delay }) {
  return (
    <Reveal delay={delay} className={clsx('group/reveal', wide && 'lg:col-span-2')}>
      <div className={clsx('group card flex h-full flex-col overflow-hidden p-6 transition-shadow duration-300 hover:shadow-[var(--shadow-raised)]', className)}>
        <span className={clsx('inline-flex size-11 items-center justify-center rounded-xl transition-transform duration-300 group-hover:scale-110 group-hover:-rotate-6', iconClassName)}>
          <Icon aria-hidden="true" className="size-5" />
        </span>
        <h3 className="mt-4 text-xl font-bold">{title}</h3>
        <p className="mt-2 text-sm leading-6 text-muted">{text}</p>
        {children && <div className="mt-6 flex-1">{children}</div>}
      </div>
    </Reveal>
  )
}

const MAP_DOTS = [
  { x: 12, y: 30, color: 'bg-brand-500' },
  { x: 28, y: 62, color: 'bg-attention-500' },
  { x: 41, y: 38, color: 'bg-water-500' },
  { x: 55, y: 70, color: 'bg-brand-500' },
  { x: 66, y: 28, color: 'bg-attention-500' },
  { x: 78, y: 58, color: 'bg-water-500' },
  { x: 90, y: 36, color: 'bg-brand-500' },
]

const JOURNEY_STEPS = ['Submitted', 'Verified', 'Assigned', 'In Progress', 'Resolved']

function Features() {
  const { features } = useSettings()

  return (
    <section id="features" className="scroll-mt-20 bg-gradient-to-b from-transparent via-surface/70 to-transparent py-16">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        <SectionHeading
          eyebrow="Features"
          title="Built for neighbors and the people who respond"
          text="Everything happens in one place, from the first photo to the final cleanup."
        />

        <div className="mt-12 grid grid-cols-1 gap-4 lg:grid-cols-3">
          <FeatureCard
            icon={MapIcon}
            title="A live map of local concerns"
            text="See verified concerns across your municipality, coloured by status. Pins are approximate and never show who reported."
            iconClassName="bg-water-100 text-water-600"
            className="bg-gradient-to-br from-surface to-water-50"
            wide
          >
            <div className="relative h-40 overflow-hidden rounded-2xl bg-gradient-to-br from-brand-50 via-surface to-water-100 ring-1 ring-line">
              <span aria-hidden="true" className="bg-dots absolute inset-0" />
              <span aria-hidden="true" className="absolute inset-y-0 right-0 w-1/5 bg-gradient-to-l from-water-100 to-transparent" />
              {MAP_DOTS.map((dot, index) => (
                <span
                  key={index}
                  aria-hidden="true"
                  className="absolute transition-transform duration-300 group-hover:-translate-y-1.5"
                  style={{ left: `${dot.x}%`, top: `${dot.y}%`, transitionDelay: `${index * 50}ms` }}
                >
                  <span className={clsx('absolute inset-0 animate-ping-soft rounded-full opacity-50', dot.color)} style={{ animationDelay: `${index * 260}ms` }} />
                  <span className={clsx('relative block size-3.5 rounded-full ring-3 ring-surface', dot.color)} />
                </span>
              ))}
            </div>
          </FeatureCard>

          <FeatureCard
            icon={Route}
            title="Track every step"
            text="Your report shows each stage, with dates and MENRO's notes."
            iconClassName="bg-brand-100 text-brand-700"
            delay={90}
          >
            <ol className="space-y-2.5">
              {JOURNEY_STEPS.map((step, index) => (
                <li
                  key={step}
                  className="flex translate-y-2 items-center gap-2.5 text-sm font-semibold text-ink-soft opacity-0 transition-[opacity,transform] duration-500 group-data-[revealed]/reveal:translate-y-0 group-data-[revealed]/reveal:opacity-100"
                  style={{ transitionDelay: `${300 + index * 140}ms` }}
                >
                  <span className="inline-flex size-6 items-center justify-center rounded-full bg-brand-100 text-brand-700">
                    <CircleCheck aria-hidden="true" className="size-4" />
                  </span>
                  {step}
                </li>
              ))}
            </ol>
          </FeatureCard>

          {features.gamification && (
            <FeatureCard
              icon={Sparkles}
              title="Earn EcoPoints and badges"
              text="Verified reports earn points. Keep going to unlock badges like Coastal Guardian."
              iconClassName="bg-surface/70 text-sun-700"
              className="surface-sun border-transparent [&_p]:text-sun-900"
            >
              <div className="flex items-end justify-between gap-3">
                <span className="font-display text-5xl font-extrabold tracking-tight text-ink">+25</span>
                <div className="flex -space-x-2">
                  {['badge-check', 'waves', 'flag', 'calendar-check'].map((icon, index) => (
                    <span
                      key={icon}
                      aria-hidden="true"
                      className="inline-flex size-10 items-center justify-center rounded-full bg-gradient-to-br from-surface to-sun-200 text-sun-800 shadow-md ring-2 ring-surface transition-transform duration-300 group-hover:-translate-y-1.5 group-hover:rotate-12"
                      style={{ transitionDelay: `${index * 60}ms` }}
                    >
                      <DynamicIcon name={icon} className="size-4.5" />
                    </span>
                  ))}
                </div>
              </div>
            </FeatureCard>
          )}

          <FeatureCard
            icon={Trophy}
            title="Missions and challenges"
            text="Join time-bound missions from your MENRO office and help your barangay climb the leaderboard."
            iconClassName="bg-coral-100 text-coral-600"
            delay={90}
          >
            <div className="rounded-xl bg-canvas p-3">
              <div className="flex items-center justify-between text-xs">
                <span className="font-semibold text-ink">Barangay Eco Challenge</span>
                <span className="tabular font-semibold text-muted">8 / 10</span>
              </div>
              <div className="mt-2 h-2.5 overflow-hidden rounded-full bg-surface ring-1 ring-line">
                <span className="block h-full w-4/5 origin-left scale-x-0 rounded-full bg-gradient-to-r from-brand-500 to-lagoon-500 transition-transform delay-300 duration-1000 group-data-[revealed]/reveal:scale-x-100" />
              </div>
            </div>
          </FeatureCard>

          <FeatureCard
            icon={EyeOff}
            title="Private by design"
            text="Only authorized MENRO personnel can see who reported. Your phone number stays with them too."
            iconClassName="bg-lagoon-100 text-lagoon-700"
            delay={180}
          >
            <div className="flex items-center gap-2 rounded-xl bg-lagoon-50 p-3 text-xs font-semibold text-lagoon-700 ring-1 ring-lagoon-100">
              <Smartphone aria-hidden="true" className="size-4 shrink-0" />
              Works in any phone browser, nothing to install.
            </div>
          </FeatureCard>
        </div>
      </div>
    </section>
  )
}

const DASHBOARD_TILES = [
  { label: 'Pending', value: '8', className: 'text-attention-700' },
  { label: 'In progress', value: '7', className: 'text-water-700' },
  { label: 'Resolved', value: '29', className: 'text-brand-700' },
]

const DASHBOARD_BARS = [
  { label: 'Illegal Dumping', value: 22 },
  { label: 'Coastal Pollution', value: 11 },
  { label: 'Waste Burning', value: 8 },
  { label: 'Water Pollution', value: 8 },
]

function Offices() {
  return (
    <section id="offices" className="scroll-mt-20 px-4 py-8 sm:px-6">
      <Reveal className="group/reveal surface-hero mx-auto grid max-w-6xl grid-cols-1 items-center gap-10 rounded-[2rem] px-6 py-12 shadow-[var(--shadow-raised)] sm:px-10 lg:grid-cols-2 lg:gap-14 lg:px-14 lg:py-16">
        <Scenery sun={false} className="absolute inset-x-0 bottom-0 -z-10 h-48 w-full opacity-60" />
        <div>
          <p className="text-xs font-semibold tracking-wide text-sun-200 uppercase">For MENRO offices</p>
          <h2 className="mt-2 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">One workspace from first report to final cleanup.</h2>
          <ul className="mt-8 grid gap-4 sm:grid-cols-2">
            {OFFICE_FEATURES.map((feature) => (
              <li key={feature.title} className="rounded-2xl bg-white/10 p-4 ring-1 ring-white/15 backdrop-blur-sm transition-colors hover:bg-white/15">
                <feature.icon aria-hidden="true" className="size-5 text-sun-200" />
                <p className="mt-2 font-semibold text-white">{feature.title}</p>
                <p className="mt-1 text-sm text-white/85">{feature.text}</p>
              </li>
            ))}
          </ul>
          <Button to="/login" variant="white" size="lg" className="mt-8 w-full sm:w-auto" iconRight={ArrowRight}>
            Sign in to your workspace
          </Button>
        </div>

        <div aria-hidden="true" className="relative">
          <div className="rotate-1 rounded-2xl bg-surface p-4 text-ink shadow-[0_30px_60px_-25px_rgb(0_0_0/0.55)] transition-transform duration-500 hover:rotate-0 sm:p-5">
            <div className="flex items-center justify-between gap-2">
              <p className="font-display text-sm font-bold">MENRO overview</p>
              <span className="rounded-full bg-canvas px-2 py-0.5 text-[10px] font-semibold text-muted">Sample data</span>
            </div>
            <div className="mt-3 grid grid-cols-3 gap-2">
              {DASHBOARD_TILES.map((tile) => (
                <div key={tile.label} className="rounded-xl bg-canvas p-2.5">
                  <p className="text-[10px] font-medium text-muted">{tile.label}</p>
                  <p className={clsx('tabular font-display text-2xl font-bold', tile.className)}>{tile.value}</p>
                </div>
              ))}
            </div>
            <p className="mt-4 text-[11px] font-bold text-ink-soft">By category</p>
            <ul className="mt-2 space-y-2">
              {DASHBOARD_BARS.map((bar, index) => (
                <li key={bar.label} className="grid grid-cols-[7rem_minmax(0,1fr)_1.5rem] items-center gap-2 text-[11px]">
                  <span className="truncate text-ink-soft">{bar.label}</span>
                  <span className="h-2.5">
                    <span
                      className="block h-full origin-left scale-x-0 rounded-r-[4px] bg-primary transition-transform duration-700 group-data-[revealed]/reveal:scale-x-100"
                      style={{ width: `${(bar.value / 22) * 100}%`, transitionDelay: `${400 + index * 120}ms` }}
                    />
                  </span>
                  <span className="tabular text-right font-semibold">{bar.value}</span>
                </li>
              ))}
            </ul>
            <p className="mt-4 flex items-center gap-2 rounded-xl bg-attention-50 p-2.5 text-[11px] font-semibold text-attention-700 ring-1 ring-attention-100">
              <TriangleAlert className="size-4 shrink-0" />3 reports past their target date
            </p>
          </div>
        </div>
      </Reveal>
    </section>
  )
}

function Faq() {
  const { branding, features } = useSettings()
  return (
    <section id="faq" className="mx-auto max-w-3xl scroll-mt-20 px-4 py-16 sm:px-6">
      <SectionHeading eyebrow="FAQ" title="Good questions" />
      <div className="mt-10 space-y-3">
        {faqs(branding.name, features).map((item, index) => (
          <Reveal key={item.question} delay={index * 60}>
            <details className="accordion group card overflow-hidden transition-colors open:border-brand-200">
              <summary className="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 font-semibold text-ink transition-colors hover:text-brand-700 [&::-webkit-details-marker]:hidden">
                {item.question}
                <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-700 transition-transform duration-300 group-open:rotate-180">
                  <ChevronDown aria-hidden="true" className="size-4" />
                </span>
              </summary>
              <p className="px-5 pb-5 text-sm leading-6 text-muted">{item.answer}</p>
            </details>
          </Reveal>
        ))}
      </div>
    </section>
  )
}

function FinalCta() {
  return (
    <section className="px-4 pb-20 sm:px-6">
      <Reveal className="surface-sun mx-auto max-w-6xl rounded-[2rem] px-6 py-14 text-center shadow-[var(--shadow-raised)] sm:px-12 sm:py-16">
        <div aria-hidden="true" className="absolute inset-0 -z-10">
          <Leaf className="absolute top-8 left-[8%] size-10 animate-float text-brand-600/25" />
          <Leaf className="absolute right-[10%] bottom-10 size-14 rotate-45 animate-float-slow text-brand-600/20" />
          <Sparkles className="absolute top-10 right-[18%] size-8 animate-float text-white/70 [animation-delay:1s]" />
          <Leaf className="absolute bottom-8 left-[22%] size-7 -rotate-12 animate-float-slow text-lagoon-600/25 [animation-delay:2s]" />
        </div>
        <h2 className="text-3xl font-extrabold tracking-tight sm:text-4xl">Your barangay is worth the report.</h2>
        <p className="mx-auto mt-3 max-w-xl text-base leading-7 text-sun-900 sm:text-lg">
          Join your neighbors and your MENRO office in keeping streets, rivers, and shorelines clean.
        </p>
        <div className="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
          <Button to="/register" variant="dark" size="lg" iconRight={ArrowRight}>
            Create your account
          </Button>
          <Button to="/login" variant="white" size="lg">
            Sign in
          </Button>
        </div>
      </Reveal>
    </section>
  )
}

function Footer() {
  const { branding } = useSettings()

  return (
    <footer className="border-t border-line bg-surface/70">
      <div className="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-10 sm:px-6 md:flex-row md:items-start md:justify-between">
        <div className="max-w-sm">
          <Link to="/" className="group inline-flex rounded-lg" aria-label={`${branding.name} home`}>
            <Logo />
          </Link>
          <p className="mt-3 text-sm leading-6 text-muted">
            Connecting residents with their Municipal Environment and Natural Resources Office to report, respond to, and resolve
            environmental concerns.
          </p>
          <BrandDetails className="mt-4" />
        </div>
        <nav aria-label="Footer">
          <ul className="flex flex-wrap gap-x-6 gap-y-2 text-sm font-semibold text-ink-soft">
            {SECTIONS.map((section) => (
              <li key={section.href}>
                <a href={section.href} className="hover:text-brand-700">
                  {section.label}
                </a>
              </li>
            ))}
            <li>
              <Link to="/login" className="hover:text-brand-700">
                Sign in
              </Link>
            </li>
            <li>
              <Link to="/register" className="hover:text-brand-700">
                Create an account
              </Link>
            </li>
            <li>
              {/* A static page outside the app, so a full page load. */}
              <a href="/privacy" className="hover:text-brand-700">
                Privacy policy
              </a>
            </li>
          </ul>
        </nav>
      </div>
      <div className="border-t border-line">
        <div className="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-5 text-xs text-muted sm:flex-row sm:justify-between sm:px-6">
          <p>{branding.name} is not an emergency dispatch service. For emergencies, contact local emergency hotlines.</p>
          <p>
            © {new Date().getFullYear()} {branding.organization || branding.name}
          </p>
        </div>
      </div>
    </footer>
  )
}

export function LandingPage() {
  useDocumentTitle()

  return (
    <div className="landing overflow-x-clip">
      <a href="#main" className="sr-only z-[1300] rounded-lg bg-surface px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
        Skip to content
      </a>
      <AnnouncementBanner />
      <LandingNav />
      <main id="main">
        <Hero />
        <Municipalities />
        <Categories />
        <section id="how" className="scroll-mt-20 px-4 py-16 sm:px-6">
          <div className="mx-auto max-w-6xl">
            <SectionHeading
              eyebrow="How it works"
              title="From photo to fixed, in four steps"
              text="Every report follows the same clear path, and you can see where yours is at any time."
            />
            <Reveal className="mt-12">
              <HowItWorks />
            </Reveal>
          </div>
        </section>
        <Features />
        <Offices />
        <Faq />
        <FinalCta />
      </main>
      <Footer />
    </div>
  )
}
