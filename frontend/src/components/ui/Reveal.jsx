import clsx from 'clsx'
import { useEffect, useRef } from 'react'

/**
 * Fades its content in the first time it scrolls into view. Content is
 * shown immediately where IntersectionObserver is missing, and the CSS
 * keeps it visible for people who prefer reduced motion.
 */
export function Reveal({ as: Tag = 'div', delay = 0, className, style, children, ...props }) {
  const ref = useRef(null)

  useEffect(() => {
    const node = ref.current
    if (!node) return undefined

    if (typeof IntersectionObserver === 'undefined') {
      node.dataset.revealed = 'true'
      return undefined
    }

    const observer = new IntersectionObserver(
      ([entry]) => {
        if (!entry.isIntersecting) return
        node.dataset.revealed = 'true'
        observer.disconnect()
      },
      { rootMargin: '0px 0px -8% 0px' },
    )
    observer.observe(node)
    return () => observer.disconnect()
  }, [])

  return (
    <Tag ref={ref} className={clsx('reveal', className)} style={delay ? { ...style, '--reveal-delay': `${delay}ms` } : style} {...props}>
      {children}
    </Tag>
  )
}
