import clsx from 'clsx'
import { useEffect, useImperativeHandle, useRef, useState } from 'react'
import { prefersReducedMotion } from '../../lib/pets'
import { PetPortrait } from './PetPortrait'

/**
 * The 3D pet. three.js loads on first use, so pages without a pet never
 * download it. Drawing pauses while the pet is off screen or the tab is
 * hidden. Without WebGL it shows the flat portrait instead.
 *
 * `ref.current.react(kind, detail)` plays a reaction: boop, play, eat
 * (detail: food key), evolve, cheer, or outfit. `ref.current.setLocomotion(
 * { moving, facing, speed, carried })` walks the pet (see petScene.js).
 */
export function PetViewer({ ref, species, coat, stage, hat, neck, mood, label, interactive = false, scenery = false, maxFps = 60, furLayers = 14, onBoop, className }) {
  const canvas = useRef(null)
  const scene = useRef(null)
  const [fallback, setFallback] = useState(false)
  // The newest props, for the scene created after three.js finishes loading.
  const latest = useRef({ appearance: null, onBoop: null })
  // The last walk requested, replayed once the scene exists.
  const locomotion = useRef(null)

  useEffect(() => {
    latest.current = { appearance: { species, coat, stage, hat: hat ?? null, neck: neck ?? null, mood }, onBoop }
  })

  useImperativeHandle(
    ref,
    () => ({
      react: (kind, detail) => scene.current?.react(kind, detail),
      setLocomotion: (next) => {
        locomotion.current = next
        scene.current?.setLocomotion(next)
      },
    }),
    [],
  )

  // Options are read once: changing them remounts the viewer (give it a key).
  useEffect(() => {
    const node = canvas.current
    if (!node) return undefined
    let disposed = false
    let visible = true
    let resizeObserver
    let intersectionObserver

    const updateActive = () => scene.current?.setActive(visible && !document.hidden)
    const onContextLost = (event) => {
      event.preventDefault()
      setFallback(true)
    }

    import('./petScene')
      .then(({ createPetScene }) => {
        if (disposed) return
        try {
          scene.current = createPetScene(node, {
            interactive,
            scenery,
            maxFps,
            furLayers,
            reducedMotion: prefersReducedMotion(),
            onBoop: () => latest.current.onBoop?.(),
          })
        } catch {
          setFallback(true)
          return
        }
        scene.current.setAppearance(latest.current.appearance)
        if (locomotion.current) scene.current.setLocomotion(locomotion.current)
        resizeObserver = new ResizeObserver(() => scene.current?.resize())
        resizeObserver.observe(node)
        intersectionObserver = new IntersectionObserver(([entry]) => {
          visible = entry.isIntersecting
          updateActive()
        })
        intersectionObserver.observe(node)
        document.addEventListener('visibilitychange', updateActive)
        node.addEventListener('webglcontextlost', onContextLost)
      })
      .catch(() => {
        if (!disposed) setFallback(true)
      })

    return () => {
      disposed = true
      resizeObserver?.disconnect()
      intersectionObserver?.disconnect()
      document.removeEventListener('visibilitychange', updateActive)
      node.removeEventListener('webglcontextlost', onContextLost)
      scene.current?.dispose()
      scene.current = null
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- see the comment above
  }, [])

  useEffect(() => {
    scene.current?.setAppearance({ species, coat, stage, hat: hat ?? null, neck: neck ?? null, mood })
  }, [species, coat, stage, hat, neck, mood])

  // The canvas is gone once the portrait shows; stop drawing to it.
  useEffect(() => {
    if (!fallback) return
    scene.current?.dispose()
    scene.current = null
  }, [fallback])

  if (fallback) {
    return (
      <div className={clsx('flex items-center justify-center', className)}>
        <PetPortrait species={species} coat={coat} stage={stage} mood={mood} title={label} className="h-3/4 max-h-64 w-auto" />
      </div>
    )
  }

  return (
    <canvas
      ref={canvas}
      role="img"
      aria-label={label}
      className={clsx('block size-full', interactive && 'cursor-grab active:cursor-grabbing', className)}
      style={{ touchAction: interactive ? 'pan-y' : 'auto' }}
    />
  )
}
