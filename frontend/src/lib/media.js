/**
 * Gallery uploads: which files are videos, and a still frame for a video
 * so the gallery has something to show before it plays. The server cannot
 * read video frames, so the uploader's browser makes the still; when it
 * cannot (an unsupported codec, for example), the post simply has none.
 */

export const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']
export const VIDEO_TYPES = ['video/mp4', 'video/quicktime']

export function isVideoFile(file) {
  return Boolean(file) && (VIDEO_TYPES.includes(file.type) || /\.(mp4|mov)$/i.test(file.name ?? ''))
}

const POSTER_EDGE = 1280
const POSTER_TIMEOUT_MS = 8000

/** A JPEG still from early in the video, or null when one cannot be made. */
export function videoPoster(file) {
  return new Promise((resolve) => {
    const url = URL.createObjectURL(file)
    const video = document.createElement('video')
    let finished = false

    const finish = (result) => {
      if (finished) return
      finished = true
      clearTimeout(timer)
      video.removeAttribute('src')
      video.load()
      URL.revokeObjectURL(url)
      resolve(result)
    }
    const timer = setTimeout(() => finish(null), POSTER_TIMEOUT_MS)

    video.muted = true
    video.playsInline = true
    video.preload = 'auto'
    video.addEventListener('error', () => finish(null), { once: true })
    video.addEventListener('loadedmetadata', () => {
      // A moment in, so the still is not a black first frame.
      video.currentTime = Math.min(0.5, (video.duration || 1) / 4)
    }, { once: true })
    video.addEventListener('seeked', () => {
      if (!video.videoWidth || !video.videoHeight) return finish(null)
      const scale = Math.min(1, POSTER_EDGE / Math.max(video.videoWidth, video.videoHeight))
      const canvas = document.createElement('canvas')
      canvas.width = Math.round(video.videoWidth * scale)
      canvas.height = Math.round(video.videoHeight * scale)
      const context = canvas.getContext('2d')
      if (!context) return finish(null)
      context.drawImage(video, 0, 0, canvas.width, canvas.height)
      canvas.toBlob((blob) => finish(blob ? new File([blob], 'poster.jpg', { type: 'image/jpeg' }) : null), 'image/jpeg', 0.8)
    }, { once: true })
    video.src = url
  })
}

/** Phones and tablets open their own camera app from a `capture` file input. */
export function prefersNativeCamera() {
  return window.matchMedia?.('(pointer: coarse)').matches ?? false
}

/** True when the browser can show a live camera preview on this page. */
export function canUseLiveCamera() {
  return Boolean(navigator.mediaDevices?.getUserMedia) && window.isSecureContext
}
