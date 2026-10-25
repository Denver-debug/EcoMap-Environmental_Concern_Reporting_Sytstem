import { Component } from 'react'

/**
 * Catches a rendering failure in an optional part of a page (for example
 * the 3D map) so the rest keeps working. Renders `fallback` instead.
 */
export class ErrorBoundary extends Component {
  state = { error: null }

  static getDerivedStateFromError(error) {
    return { error }
  }

  componentDidCatch(error) {
    this.props.onError?.(error)
  }

  render() {
    return this.state.error ? (this.props.fallback ?? null) : this.props.children
  }
}
