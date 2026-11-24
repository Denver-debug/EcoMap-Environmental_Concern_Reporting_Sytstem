import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { availableModes, BARANGAY_SHADES, barangayPlaces, geojsonBounds, periodDays, placesExtent, resolutionRate, shadeColor, shadeIndex } from './analyticsMap.js'

const square = {
  type: 'Polygon',
  coordinates: [
    [
      [121.4, 12.9],
      [121.5, 12.9],
      [121.5, 13.0],
      [121.4, 13.0],
      [121.4, 12.9],
    ],
  ],
}

describe('shadeIndex', () => {
  it('has no shade without reports', () => {
    assert.equal(shadeIndex(0, 10), -1)
    assert.equal(shadeIndex(3, 0), -1)
    assert.equal(shadeColor(0, 10), null)
  })

  it('gives the busiest barangay the darkest shade and splits the rest evenly', () => {
    assert.equal(shadeIndex(10, 10), BARANGAY_SHADES.length - 1)
    assert.equal(shadeIndex(1, 10), 0)
    assert.equal(shadeIndex(2, 10), 0)
    assert.equal(shadeIndex(3, 10), 1)
    assert.equal(shadeIndex(6, 10), 2)
    assert.equal(shadeColor(10, 10), BARANGAY_SHADES.at(-1))
  })
})

describe('geojsonBounds', () => {
  it('reads polygons, multipolygons, features, and collections as [lng, lat]', () => {
    const expected = [
      [12.9, 121.4],
      [13.0, 121.5],
    ]
    assert.deepEqual(geojsonBounds(square), expected)
    assert.deepEqual(geojsonBounds({ type: 'Feature', geometry: square }), expected)
    assert.deepEqual(geojsonBounds({ type: 'FeatureCollection', features: [{ type: 'Feature', geometry: square }] }), expected)
    assert.deepEqual(geojsonBounds({ type: 'MultiPolygon', coordinates: [square.coordinates] }), expected)
  })

  it('returns null when there are no positions', () => {
    assert.equal(geojsonBounds(null), null)
    assert.equal(geojsonBounds({ type: 'Polygon', coordinates: [] }), null)
  })
})

describe('barangayPlaces', () => {
  const barangays = [
    { id: 1, name: 'Agos', boundary: square, centroid: null },
    { id: 2, name: 'Banus', boundary: null, centroid: { lat: 12.95, lng: 121.45 } },
    { id: 3, name: 'Kawit', boundary: null, centroid: null },
    { id: 4, name: 'Narra', boundary: null, centroid: null },
  ]
  const rows = [
    { id: 1, name: 'Agos', count: 4, resolved: 1 },
    { id: 2, name: 'Banus', count: 2, resolved: 2 },
    { id: 3, name: 'Kawit', count: 3, resolved: 0 },
    { id: 4, name: 'Narra', count: 1, resolved: 0 },
    { id: null, name: 'Barangay not specified', count: 5, resolved: 0 },
  ]

  it('uses the boundary, then the centroid, then the average report position', () => {
    const markers = [
      { barangay: 'Kawit', lat: 12.9, lng: 121.4 },
      { barangay: 'Kawit', lat: 13.0, lng: 121.6 },
    ]
    const { places, unmapped, max } = barangayPlaces(barangays, rows, markers)

    assert.deepEqual(
      places.map((place) => [place.id, place.count, place.approximate]),
      [
        [1, 4, false],
        [2, 2, false],
        [3, 3, true],
      ],
    )
    assert.deepEqual(places[0].bounds, geojsonBounds(square))
    assert.deepEqual(places[1].point, { lat: 12.95, lng: 121.45 })
    assert.ok(Math.abs(places[2].point.lat - 12.95) < 1e-9)
    assert.ok(Math.abs(places[2].point.lng - 121.5) < 1e-9)
    assert.equal(unmapped, 1, 'Narra had a report but no location')
    assert.equal(max, 4)
  })

  it('falls back to recurring locations, weighted by their counts, when there are no markers', () => {
    const hotspots = [
      { barangay: 'Narra', lat: 12.9, lng: 121.4, count: 3 },
      { barangay: 'Narra', lat: 13.0, lng: 121.5, count: 1 },
      { barangay: null, lat: 12.0, lng: 121.0, count: 9 },
    ]
    const { places, unmapped } = barangayPlaces(barangays, rows, [], hotspots)
    const narra = places.find((place) => place.id === 4)

    assert.ok(Math.abs(narra.point.lat - 12.925) < 1e-9)
    assert.ok(Math.abs(narra.point.lng - 121.425) < 1e-9)
    assert.equal(narra.approximate, true)
    assert.equal(unmapped, 1, 'Kawit has neither markers nor recurring locations here')
  })

  it('handles missing configuration and rows', () => {
    assert.deepEqual(barangayPlaces(undefined, undefined), { places: [], unmapped: 0, max: 0 })
    assert.equal(barangayPlaces(barangays, []).places[0].count, 0)
  })
})

describe('placesExtent', () => {
  it('frames boundaries by their corners and points by themselves', () => {
    assert.deepEqual(
      placesExtent([
        { bounds: [[1, 2], [3, 4]], point: null },
        { bounds: null, point: { lat: 5, lng: 6 } },
        { bounds: null, point: null },
      ]),
      [[1, 2], [3, 4], [5, 6]],
    )
  })
})

describe('periodDays', () => {
  it('counts whole days in an ISO period', () => {
    assert.equal(periodDays({ from: '2026-10-25T16:00:00+00:00', to: '2026-11-24T15:59:59+00:00' }), 30)
    assert.equal(periodDays({ from: '2026-11-24T00:00:00Z', to: '2026-11-24T01:00:00Z' }), 1)
    assert.equal(periodDays({ from: 'nonsense', to: '2026-11-24T00:00:00Z' }), null)
  })
})

describe('resolutionRate', () => {
  it('leaves rejected and duplicate reports out of the base', () => {
    assert.equal(resolutionRate({ total: 12, rejected: 1, duplicate: 1, resolved: 5 }), 50)
    assert.equal(resolutionRate({ total: 2, rejected: 1, duplicate: 1, resolved: 0 }), null)
    assert.equal(resolutionRate(null), null)
  })
})

describe('availableModes', () => {
  it('keeps report markers and risk scores for MENRO staff', () => {
    assert.deepEqual(availableModes(true), ['markers', 'risk', 'barangays'])
    assert.deepEqual(availableModes(false), ['barangays'])
  })
})
