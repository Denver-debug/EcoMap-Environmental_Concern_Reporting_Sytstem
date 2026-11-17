import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { clusterByGrid, groupIdentical, shouldCluster } from './cluster.js'

// 1 degree = 1000 px keeps the arithmetic readable.
const project = (marker) => ({ x: marker.lng * 1000, y: -marker.lat * 1000 })

describe('shouldCluster', () => {
  it('clusters dense maps below street level only', () => {
    assert.equal(shouldCluster(30, 14), true)
    assert.equal(shouldCluster(29, 14), false)
    assert.equal(shouldCluster(500, 17), false)
  })
})

describe('clusterByGrid', () => {
  it('merges markers that share a grid cell and keeps isolated ones single', () => {
    const markers = [
      { id: 1, lat: 12.0, lng: 121.0 },
      { id: 2, lat: 12.01, lng: 121.01 },
      { id: 3, lat: 12.5, lng: 121.5 },
    ]

    const groups = clusterByGrid(markers, { project, cellSize: 64 })
    const cluster = groups.find((group) => group.type === 'cluster')
    const single = groups.find((group) => group.type === 'single')

    assert.equal(groups.length, 2)
    assert.equal(cluster.count, 2)
    assert.deepEqual(cluster.members.map((member) => member.id), [1, 2])
    assert.ok(Math.abs(cluster.lat - 12.005) < 1e-9)
    assert.deepEqual(cluster.bounds, { south: 12.0, west: 121.0, north: 12.01, east: 121.01 })
    assert.equal(single.marker.id, 3)
  })

  it('marks a cluster whose members share one point as a stack', () => {
    const groups = clusterByGrid(
      [
        { id: 1, lat: 12.973, lng: 121.479 },
        { id: 2, lat: 12.973, lng: 121.479 },
      ],
      { project },
    )

    assert.equal(groups.length, 1)
    assert.equal(groups[0].type, 'stack')
    assert.equal(groups[0].count, 2)
  })
})

describe('groupIdentical', () => {
  it('stacks only exactly coinciding markers', () => {
    const groups = groupIdentical([
      { id: 1, lat: 12.973, lng: 121.479 },
      { id: 2, lat: 12.973, lng: 121.479 },
      { id: 3, lat: 12.974, lng: 121.479 },
    ])

    assert.deepEqual(
      groups.map((group) => group.type),
      ['stack', 'single'],
    )
  })
})
