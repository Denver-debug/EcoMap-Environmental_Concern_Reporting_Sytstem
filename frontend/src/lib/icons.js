import {
  Award,
  BadgeCheck,
  CalendarCheck,
  Camera,
  CircleHelp,
  Droplets,
  Flag,
  Flame,
  HandHeart,
  Leaf,
  Medal,
  PackageX,
  ShieldCheck,
  Sparkles,
  Star,
  Trash2,
  Trees,
  Trophy,
  Waves,
} from 'lucide-react'

/** Icon names stored in the database (categories, badges) → components. */
const ICONS = {
  award: Award,
  'badge-check': BadgeCheck,
  'calendar-check': CalendarCheck,
  camera: Camera,
  'circle-help': CircleHelp,
  droplets: Droplets,
  flag: Flag,
  flame: Flame,
  'hand-heart': HandHeart,
  leaf: Leaf,
  medal: Medal,
  'package-x': PackageX,
  'shield-check': ShieldCheck,
  sparkles: Sparkles,
  star: Star,
  'trash-2': Trash2,
  trees: Trees,
  trophy: Trophy,
  waves: Waves,
}

export function iconFor(name, fallback = Leaf) {
  return ICONS[name] ?? fallback
}

export const ICON_OPTIONS = Object.keys(ICONS)
