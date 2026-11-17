import { ClipboardList, Globe, House, Settings, ShieldCheck } from 'lucide-react'

/**
 * Links to the other areas a user may open, for the account menu. The
 * flags come from the server; every area still enforces access itself.
 */
export function areaLinks(user, current) {
  if (!user) return []
  const abilities = user.abilities ?? {}
  const links = []

  if (abilities.manage_platform && current !== 'admin') links.push({ to: '/admin', label: 'Platform administration', icon: ShieldCheck })
  if (abilities.access_menro && current !== 'menro') links.push({ to: '/menro', label: 'MENRO workspace', icon: ClipboardList })
  if (abilities.view_district && !abilities.manage_platform && current !== 'district') links.push({ to: '/district', label: 'District overview', icon: Globe })
  if (current !== 'community') links.push({ to: '/app', label: 'Community view', icon: House })

  const accountPath = { community: '/app/profile', menro: '/menro/account', admin: '/admin/account', district: '/district/account' }[current]
  links.push({ to: accountPath, label: 'Account settings', icon: Settings })

  return links
}
