import { createElement } from 'react'
import { iconFor } from '../../lib/icons'

/** Renders an icon whose name is stored in the database (categories, badges). */
export function DynamicIcon({ name, ...props }) {
  return createElement(iconFor(name), { 'aria-hidden': true, ...props })
}
