import {
  AdditiveBlending,
  BufferAttribute,
  BufferGeometry,
  CanvasTexture,
  CapsuleGeometry,
  CatmullRomCurve3,
  CircleGeometry,
  Color,
  ConeGeometry,
  CylinderGeometry,
  DataTexture,
  DirectionalLight,
  DoubleSide,
  ExtrudeGeometry,
  Group,
  HemisphereLight,
  MathUtils,
  Mesh,
  MeshBasicMaterial,
  MeshPhysicalMaterial,
  MeshStandardMaterial,
  NearestFilter,
  NeutralToneMapping,
  PerspectiveCamera,
  PMREMGenerator,
  Raycaster,
  RedFormat,
  RepeatWrapping,
  Scene,
  Shape,
  SphereGeometry,
  Sprite,
  SpriteMaterial,
  SRGBColorSpace,
  TorusGeometry,
  TubeGeometry,
  Vector2,
  Vector3,
  WebGLRenderer,
} from 'three'
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js'

/**
 * The 3D eco pet: a plush, fluffy creature built from simple shapes, so it
 * needs no model files. Fur is drawn as stacked shells over each part, and
 * markings are painted per species. Each life stage changes its
 * proportions and adds flourishes; outfits attach to its head and neck.
 * The pet sits, walks, breathes, blinks, and watches the pointer, and
 * reacts to being fed, played with, evolved, or booped. On the pet page it
 * wanders its island; elsewhere the caller walks it with setLocomotion().
 *
 * createPetScene() throws when the browser cannot create a WebGL context;
 * the caller shows a flat portrait instead.
 */

const FORWARD = new Vector3(0, 0, 1)
const NOSE = '#1d1819'
const PINK = '#f2a5b4'
const CHEEK = '#ff9db0'
const CREAM = '#fbf7f0'

/** Proportions per life stage (1 baby ... 5 legend): babies are mostly head. */
const STAGES = {
  1: { scale: 0.8, head: 1.14, body: 0.86, legs: 0.84 },
  2: { scale: 0.9, head: 1.07, body: 0.93, legs: 0.92 },
  3: { scale: 1, head: 1, body: 1, legs: 1 },
  4: { scale: 1.05, head: 1, body: 1.03, legs: 1.04 },
  5: { scale: 1.1, head: 1, body: 1.05, legs: 1.06 },
}

/**
 * How each species looks: eye colour, face markings, paws and legs, and
 * whether it has fur (the drakelet has smooth scales).
 */
const LOOKS = {
  dog: { eye: '#3f93dc', face: 'husky', fur: true, paws: 'light', legs: 'socks', blush: true },
  cat: { eye: '#79bf45', face: 'tabby', fur: true, paws: 'light', legs: 'coat', blush: true },
  leafbun: { eye: '#7a4f33', face: 'muzzle', fur: true, paws: 'light', legs: 'coat', blush: true },
  sparkit: { eye: '#3b2a24', face: 'muzzle', fur: true, paws: 'coat', legs: 'coat', blush: false },
  emberfox: { eye: '#e48b26', face: 'fox', fur: true, paws: 'dark', legs: 'boots', blush: true },
  tidalot: { eye: '#2a5f93', face: 'otter', fur: true, paws: 'dark', legs: 'coat', blush: true },
  drakelet: { eye: '#f2b52b', face: 'dragon', fur: false, paws: 'coat', legs: 'coat', blush: true, slit: true },
}

/** Head radii; markings and features are placed on this ellipsoid. */
const HEAD = [0.6, 0.54, 0.52]

/** How far the torso tips back when the pet sits. */
const SIT = 0.5

const smooth = (edge0, edge1, x) => {
  const t = Math.min(1, Math.max(0, (x - edge0) / (edge1 - edge0)))
  return t * t * (3 - 2 * t)
}

const unit = (x, y, z) => {
  const length = Math.hypot(x, y, z)
  return [x / length, y / length, z / length]
}

const chord = (x, y, z, d) => Math.hypot(x - d[0], y - d[1], z - d[2])

const mixRgb = (out, a, b, t) => {
  out[0] = a[0] + (b[0] - a[0]) * t
  out[1] = a[1] + (b[1] - a[1]) * t
  out[2] = a[2] + (b[2] - a[2]) * t
}

const srgb = (color) => {
  const target = { r: 0, g: 0, b: 0 }
  new Color(color).getRGB(target, SRGBColorSpace)
  return [target.r, target.g, target.b]
}

const angleDelta = (from, to) => Math.atan2(Math.sin(to - from), Math.cos(to - from))

const approach = (value, goal, rate) => value + (goal - value) * Math.min(1, rate)

const easeOut = (t) => 1 - (1 - t) ** 3
const hop = (t) => Math.sin(Math.PI * Math.min(1, Math.max(0, t)))

/** A unit sphere with its poles on the sides, where fur bunches least visibly. */
function ballGeometry() {
  const geometry = new SphereGeometry(1, 40, 28)
  geometry.rotateZ(Math.PI / 2)
  return geometry
}

/** Recompute normals and average them where the sphere's seam and poles repeat a vertex. */
function smoothNormals(geometry) {
  geometry.computeVertexNormals()
  const position = geometry.attributes.position
  const normal = geometry.attributes.normal
  const sums = new Map()
  const keyOf = (index) => `${Math.round(position.getX(index) * 1e4)},${Math.round(position.getY(index) * 1e4)},${Math.round(position.getZ(index) * 1e4)}`
  for (let index = 0; index < position.count; index += 1) {
    const key = keyOf(index)
    const sum = sums.get(key) ?? new Vector3()
    sum.x += normal.getX(index)
    sum.y += normal.getY(index)
    sum.z += normal.getZ(index)
    sums.set(key, sum)
  }
  for (let index = 0; index < position.count; index += 1) {
    const sum = sums.get(keyOf(index)).clone().normalize()
    normal.setXYZ(index, sum.x, sum.y, sum.z)
  }
}

/** A rounded teardrop pointing up (+y): ears, tufts, and horns. */
function earGeometry() {
  const geometry = new SphereGeometry(1, 28, 20)
  const position = geometry.attributes.position
  for (let index = 0; index < position.count; index += 1) {
    const rise = (position.getY(index) + 1) / 2
    const taper = 1 - 0.82 * rise ** 1.7
    position.setX(index, position.getX(index) * taper)
    position.setZ(index, position.getZ(index) * taper)
  }
  smoothNormals(geometry)
  return geometry
}

/** A dome facing +z with flat front-on texture coordinates, for the eyes. */
function eyeGeometry() {
  const geometry = new SphereGeometry(1, 32, 16, 0, Math.PI * 2, 0, Math.PI / 2)
  geometry.rotateX(Math.PI / 2)
  const position = geometry.attributes.position
  const uv = geometry.attributes.uv
  for (let index = 0; index < position.count; index += 1) {
    uv.setXY(index, position.getX(index) * 0.5 + 0.5, position.getY(index) * 0.5 + 0.5)
  }
  return geometry
}

/**
 * `layers` copies of a geometry, each tagged with its height in the fur
 * (0 is the skin, 1 the tips). The fur shader pushes each copy out along
 * the normal and cuts it into strands.
 */
function shellGeometry(base, layers) {
  const geometry = new BufferGeometry()
  const total = layers + 1
  const vertexCount = base.attributes.position.count
  for (const name of ['position', 'normal', 'uv']) {
    const source = base.attributes[name].array
    const array = new Float32Array(source.length * total)
    for (let layer = 0; layer < total; layer += 1) array.set(source, layer * source.length)
    geometry.setAttribute(name, new BufferAttribute(array, base.attributes[name].itemSize))
  }
  const shell = new Float32Array(vertexCount * total)
  for (let layer = 0; layer < total; layer += 1) shell.fill(layers === 0 ? 0 : layer / layers, layer * vertexCount, (layer + 1) * vertexCount)
  geometry.setAttribute('furShell', new BufferAttribute(shell, 1))
  const index = base.index.array
  const indices = new Uint32Array(index.length * total)
  for (let layer = 0; layer < total; layer += 1) {
    const offset = layer * vertexCount
    for (let item = 0; item < index.length; item += 1) indices[layer * index.length + item] = index[item] + offset
  }
  geometry.setIndex(new BufferAttribute(indices, 1))
  return geometry
}

/** Random strand lengths, one per texel. */
function strandTexture() {
  const size = 64
  const data = new Uint8Array(size * size)
  for (let index = 0; index < data.length; index += 1) data[index] = 50 + Math.floor(Math.random() * 205)
  const texture = new DataTexture(data, size, size, RedFormat)
  texture.wrapS = RepeatWrapping
  texture.wrapT = RepeatWrapping
  texture.minFilter = NearestFilter
  texture.magFilter = NearestFilter
  texture.needsUpdate = true
  return texture
}

/**
 * A soft, velvety material whose shells become strands of fur. Inner
 * shells are darker, which gives the fur its depth.
 */
function furMaterial(map, uniforms, furScale = 1) {
  const material = new MeshPhysicalMaterial({ map, roughness: 0.95, sheen: 0.8, sheenRoughness: 0.45, sheenColor: new Color('#ffffff') })
  material.onBeforeCompile = (shader) => {
    shader.uniforms.furLength = uniforms.furLength
    shader.uniforms.furNoise = uniforms.furNoise
    shader.uniforms.furScale = { value: furScale }
    shader.vertexShader = shader.vertexShader.replace('#include <common>', '#include <common>\nattribute float furShell;\nuniform float furLength;\nuniform float furScale;\nvarying float vFurShell;').replace(
      '#include <project_vertex>',
      `vec4 mvPosition = modelViewMatrix * vec4( transformed, 1.0 );
      vec3 furDirection = normalize( transformedNormal ) + ( viewMatrix * vec4( 0.0, -0.5 * furShell, 0.0, 0.0 ) ).xyz;
      mvPosition.xyz += furDirection * furShell * furLength * furScale;
      gl_Position = projectionMatrix * mvPosition;
      vFurShell = furShell;`,
    )
    shader.fragmentShader = shader.fragmentShader.replace('#include <common>', '#include <common>\nuniform sampler2D furNoise;\nvarying float vFurShell;').replace(
      '#include <map_fragment>',
      `#include <map_fragment>
      if ( vFurShell > 0.0 ) {
        vec2 cell = vMapUv * vec2( 256.0, 128.0 );
        float strand = texture2D( furNoise, ( floor( cell ) + 0.5 ) / 64.0 ).r;
        float radius = length( fract( cell ) - 0.5 );
        if ( strand < vFurShell || radius > 0.72 * ( 1.0 - vFurShell * 0.65 ) ) discard;
      }
      diffuseColor.rgb *= mix( 0.6, 1.05, vFurShell );`,
    )
  }
  material.customProgramCacheKey = () => 'eco-pet-fur'
  return material
}

/**
 * Paint a sphere's texture from a function of the direction on it, so
 * markings follow the part however it is stretched. `sideways` matches
 * ballGeometry(), whose poles were turned to the sides.
 */
function paint(markings, sideways = true) {
  const width = 256
  const height = 128
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const context = canvas.getContext('2d')
  const image = context.createImageData(width, height)
  const out = [0, 0, 0]
  for (let row = 0; row < height; row += 1) {
    const theta = ((row + 0.5) / height) * Math.PI
    for (let column = 0; column < width; column += 1) {
      const phi = ((column + 0.5) / width) * Math.PI * 2
      let x = -Math.cos(phi) * Math.sin(theta)
      let y = Math.cos(theta)
      const z = Math.sin(phi) * Math.sin(theta)
      if (sideways) [x, y] = [-y, x]
      markings(x, y, z, out)
      // A little grain, so the fur is not one flat colour.
      const grain = 0.96 + ((Math.sin(column * 12.9898 + row * 78.233) * 43758.5453) % 1 + 1) % 1 * 0.08
      const offset = (row * width + column) * 4
      image.data[offset] = Math.min(255, out[0] * grain * 255)
      image.data[offset + 1] = Math.min(255, out[1] * grain * 255)
      image.data[offset + 2] = Math.min(255, out[2] * grain * 255)
      image.data[offset + 3] = 255
    }
  }
  context.putImageData(image, 0, 0)
  const texture = new CanvasTexture(canvas)
  texture.colorSpace = SRGBColorSpace
  return texture
}

const BROW = unit(0.33, 0.35, 0.88)

/** Face markings per species: the husky mask, tabby stripes, a fox's white cheeks... */
function faceMarkings(face, colors) {
  const { base, light, dark } = colors
  return (x, y, z, out) => {
    let white
    let stripes = 0
    if (face === 'husky') {
      white = smooth(0.12, -0.08, y) * smooth(-0.3, 0.2, z)
      for (const side of [-1, 1]) white = Math.max(white, smooth(0.2, 0.12, chord(x, y, z, [side * BROW[0], BROW[1], BROW[2]])))
      white *= 1 - smooth(0.15, 0.07, Math.abs(x)) * smooth(-0.14, 0.08, y) * smooth(0, 0.3, z)
    } else if (face === 'tabby') {
      white = smooth(-0.08, -0.32, y) * smooth(0.3, 0.7, z)
      for (const offset of [-0.17, 0, 0.17]) stripes = Math.max(stripes, smooth(0.055, 0.025, Math.abs(x - offset)) * smooth(0.38, 0.6, y) * smooth(0.2, 0.4, z))
    } else if (face === 'fox') {
      white = smooth(0.0, -0.2, y - Math.abs(x) * 0.25) * smooth(-0.4, 0.1, z)
    } else if (face === 'otter') {
      white = smooth(0.2, 0.6, z) * smooth(0.3, 0.02, y)
    } else if (face === 'dragon') {
      white = smooth(-0.22, -0.5, y) * smooth(0.0, 0.5, z)
    } else {
      white = smooth(0.0, -0.25, y) * smooth(0.25, 0.65, z)
    }
    mixRgb(out, base, light, white)
    if (stripes) mixRgb(out, out, dark, stripes * 0.8)
  }
}

/** A light chest and belly; the drakelet's belly is made of plates. */
function bellyMarkings(face, colors) {
  const chest = face === 'husky' ? [-0.2, 0.35] : [0.15, 0.6]
  return (x, y, z, out) => {
    let white = Math.max(smooth(chest[0], chest[1], z) * smooth(0.75, 0.05, y), smooth(-0.3, -0.72, y))
    if (face === 'dragon') white = smooth(-0.05, -0.4, y) * (0.82 + 0.18 * smooth(-0.3, 0.3, Math.sin(z * 15)))
    mixRgb(out, colors.base, colors.light, white)
  }
}

function legMarkings(legs, colors) {
  return (x, y, z, out) => {
    if (legs === 'socks') mixRgb(out, colors.base, colors.light, smooth(0.15, -0.35, y))
    else if (legs === 'boots') mixRgb(out, colors.base, colors.dark, smooth(0.25, -0.25, y))
    else mixRgb(out, colors.base, colors.base, 0)
  }
}

const PADS = [unit(0, -0.95, -0.25), unit(-0.42, -0.72, 0.52), unit(0, -0.68, 0.72), unit(0.42, -0.72, 0.52)]

/** A paw with soft pads underneath, which show when the pet sits. */
function pawMarkings(fill, colors) {
  return (x, y, z, out) => {
    let pad = smooth(0.5, 0.38, chord(x, y, z, PADS[0]))
    for (let index = 1; index < PADS.length; index += 1) pad = Math.max(pad, smooth(0.3, 0.2, chord(x, y, z, PADS[index])))
    mixRgb(out, fill, colors.pad, pad)
  }
}

/** An ear: the coat outside, a soft inner colour in front, and an optional tip. */
function earMarkings(inner, tip, colors) {
  return (x, y, z, out) => {
    mixRgb(out, colors.base, inner, smooth(0.15, 0.55, z) * smooth(0.9, 0.55, y))
    if (tip) mixRgb(out, out, tip, smooth(0.4, 0.65, y))
  }
}

function plain(color) {
  return (x, y, z, out) => mixRgb(out, color, color, 0)
}

/** Heart, sparkle, glow, spark, ember, and bubble sprites for reactions. */
function particleTexture(kind) {
  const canvas = document.createElement('canvas')
  canvas.width = 64
  canvas.height = 64
  const context = canvas.getContext('2d')

  const star = (points, outer, inner, color) => {
    context.fillStyle = color
    context.beginPath()
    for (let point = 0; point < points * 2; point += 1) {
      const radius = point % 2 === 0 ? outer : inner
      const angle = (point / (points * 2)) * Math.PI * 2 - Math.PI / 2
      context.lineTo(32 + Math.cos(angle) * radius, 32 + Math.sin(angle) * radius)
    }
    context.closePath()
    context.fill()
  }
  const radial = (stops) => {
    const gradient = context.createRadialGradient(32, 32, 0, 32, 32, 32)
    stops.forEach(([at, color]) => gradient.addColorStop(at, color))
    context.fillStyle = gradient
    context.fillRect(0, 0, 64, 64)
  }

  if (kind === 'heart') {
    context.fillStyle = '#ff5d7a'
    context.beginPath()
    context.moveTo(32, 54)
    context.bezierCurveTo(4, 36, 6, 10, 22, 10)
    context.bezierCurveTo(28, 10, 32, 15, 32, 19)
    context.bezierCurveTo(32, 15, 36, 10, 42, 10)
    context.bezierCurveTo(58, 10, 60, 36, 32, 54)
    context.fill()
  } else if (kind === 'sparkle') {
    star(4, 30, 9, '#ffd44d')
  } else if (kind === 'spark') {
    radial([[0, 'rgba(210, 250, 255, 0.9)'], [0.35, 'rgba(90, 220, 255, 0.35)'], [1, 'rgba(60, 200, 255, 0)']])
    star(4, 28, 4, '#e6fdff')
  } else if (kind === 'ember') {
    radial([[0, 'rgba(255, 240, 180, 1)'], [0.3, 'rgba(255, 150, 50, 0.8)'], [1, 'rgba(255, 90, 20, 0)']])
  } else if (kind === 'bubble') {
    radial([[0, 'rgba(200, 235, 255, 0.05)'], [0.78, 'rgba(200, 235, 255, 0.25)'], [0.88, 'rgba(240, 250, 255, 0.9)'], [1, 'rgba(240, 250, 255, 0)']])
    context.fillStyle = 'rgba(255, 255, 255, 0.95)'
    context.beginPath()
    context.ellipse(22, 20, 6, 4, -0.6, 0, Math.PI * 2)
    context.fill()
  } else {
    radial([[0, 'rgba(255, 236, 160, 0.9)'], [0.45, 'rgba(255, 210, 90, 0.35)'], [1, 'rgba(255, 200, 80, 0)']])
  }

  const texture = new CanvasTexture(canvas)
  texture.colorSpace = SRGBColorSpace
  return texture
}

/** A soft round shadow drawn on a canvas, cheaper than real shadows. */
function blobTexture() {
  const canvas = document.createElement('canvas')
  canvas.width = 128
  canvas.height = 128
  const context = canvas.getContext('2d')
  const gradient = context.createRadialGradient(64, 64, 4, 64, 64, 62)
  gradient.addColorStop(0, 'rgba(6, 40, 30, 0.42)')
  gradient.addColorStop(1, 'rgba(6, 40, 30, 0)')
  context.fillStyle = gradient
  context.fillRect(0, 0, 128, 128)
  return new CanvasTexture(canvas)
}

/** Big glossy cartoon eyes: a wide iris, a round (or slit) pupil, and two catchlights. */
function eyeTexture(iris, slit) {
  const canvas = document.createElement('canvas')
  canvas.width = 128
  canvas.height = 128
  const context = canvas.getContext('2d')
  const color = new Color(iris)
  const lighter = `#${color.clone().lerp(new Color('#ffffff'), 0.45).getHexString()}`
  const darker = `#${color.clone().multiplyScalar(0.45).getHexString()}`

  context.fillStyle = '#fbfbff'
  context.fillRect(0, 0, 128, 128)
  const gradient = context.createRadialGradient(64, 80, 4, 64, 64, 50)
  gradient.addColorStop(0, lighter)
  gradient.addColorStop(0.6, iris)
  gradient.addColorStop(1, darker)
  context.fillStyle = gradient
  context.beginPath()
  context.arc(64, 64, 49, 0, Math.PI * 2)
  context.fill()
  context.lineWidth = 4
  context.strokeStyle = 'rgba(15, 18, 30, 0.6)'
  context.stroke()
  context.fillStyle = '#0c0a10'
  context.beginPath()
  if (slit) context.ellipse(64, 64, 8, 34, 0, 0, Math.PI * 2)
  else context.arc(64, 64, 24, 0, Math.PI * 2)
  context.fill()
  context.fillStyle = '#ffffff'
  context.beginPath()
  context.ellipse(47, 45, 14, 11, -0.5, 0, Math.PI * 2)
  context.fill()
  context.beginPath()
  context.arc(80, 84, 6, 0, Math.PI * 2)
  context.fill()

  const texture = new CanvasTexture(canvas)
  texture.colorSpace = SRGBColorSpace
  return texture
}

const shapeFrom = (points) => {
  const shape = new Shape()
  shape.moveTo(...points[0])
  points.slice(1).forEach((point) => shape.lineTo(...point))
  shape.closePath()
  return shape
}

const BOLT = [[-0.2, 0.5], [0.25, 0.5], [0.05, 0.1], [0.3, 0.1], [-0.2, -0.55], [-0.02, -0.05], [-0.28, -0.05]]

export function createPetScene(canvas, { interactive = false, scenery = false, reducedMotion = false, maxFps = 60, furLayers = 14, onBoop } = {}) {
  const renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'low-power' })
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2))
  renderer.outputColorSpace = SRGBColorSpace
  renderer.toneMapping = NeutralToneMapping

  const scene = new Scene()
  const camera = new PerspectiveCamera(30, 1, 0.1, 50)
  const target = new Vector3(0, scenery ? 0.9 : 1, 0)
  camera.position.set(0, scenery ? 2.6 : 1.6, scenery ? 8.4 : 5.8)
  camera.lookAt(target)

  // Soft studio light for the fur's sheen and the eyes' gloss, a warm key, and a cool rim.
  const pmrem = new PMREMGenerator(renderer)
  const room = new RoomEnvironment()
  const environment = pmrem.fromScene(room, 0.04).texture
  room.dispose()
  pmrem.dispose()
  scene.environment = environment
  scene.environmentIntensity = 0.6
  scene.add(new HemisphereLight('#ffffff', '#b8d8ae', 0.9))
  const sun = new DirectionalLight('#fff3e2', 2)
  sun.position.set(3, 5, 4)
  scene.add(sun)
  const rim = new DirectionalLight('#d4eaff', 1.3)
  rim.position.set(-4, 3, -3)
  scene.add(rim)

  // Owned resources, released in dispose(). Pet parts are tracked
  // separately because they are rebuilt whenever the appearance changes.
  const textures = {
    blob: blobTexture(),
    heart: particleTexture('heart'),
    sparkle: particleTexture('sparkle'),
    glow: particleTexture('glow'),
    spark: particleTexture('spark'),
    ember: particleTexture('ember'),
    bubble: particleTexture('bubble'),
  }
  const furUniforms = { furLength: { value: 0.05 }, furNoise: { value: strandTexture() } }
  const ballBase = ballGeometry()
  const earBase = earGeometry()
  const shapes = {
    ball: shellGeometry(ballBase, furLayers),
    ear: shellGeometry(earBase, furLayers),
    smoothBall: ballBase,
    smoothEar: earBase,
    eye: eyeGeometry(),
    brow: new CapsuleGeometry(0.016, 0.08, 4, 8),
  }
  const sceneDisposables = [environment, furUniforms.furNoise.value, ...Object.values(shapes)]
  let petDisposables = []

  const track = (item, list = petDisposables) => {
    list.push(item)
    return item
  }
  const matte = (color, extra = {}, list = petDisposables) => track(new MeshStandardMaterial({ color, roughness: 0.75, ...extra }), list)
  const glossy = (color, extra = {}) => track(new MeshPhysicalMaterial({ color, roughness: 0.25, clearcoat: 1, clearcoatRoughness: 0.08, ...extra }))
  const metal = (color) => track(new MeshStandardMaterial({ color, roughness: 0.3, metalness: 0.7 }))
  const glow = (color, extra = {}) => track(new MeshBasicMaterial({ color, ...extra }))
  const mesh = (geometryInstance, material, position = [0, 0, 0], scale = [1, 1, 1]) => {
    const item = new Mesh(geometryInstance, material)
    item.position.set(...position)
    item.scale.set(...scale)
    return item
  }

  // Ground: a soft shadow, and on the pet page a small grassy island.
  const shadow = mesh(track(new CircleGeometry(0.95, 32), sceneDisposables), track(new MeshBasicMaterial({ map: textures.blob, transparent: true, depthWrite: false }), sceneDisposables), [0, 0.012, 0.05])
  shadow.rotation.x = -Math.PI / 2
  scene.add(shadow)

  if (scenery) {
    const island = new Group()
    island.add(mesh(track(new CylinderGeometry(2.3, 2.05, 0.32, 48), sceneDisposables), matte('#86c96f', { roughness: 0.95 }, sceneDisposables), [0, -0.16, 0]))
    island.add(mesh(track(new CylinderGeometry(2.04, 1.5, 0.55, 48), sceneDisposables), matte('#9a6b45', { roughness: 0.95 }, sceneDisposables), [0, -0.59, 0]))
    const trunk = track(new CylinderGeometry(0.07, 0.1, 0.5, 10), sceneDisposables)
    const crown = track(new ConeGeometry(0.42, 1.0, 12), sceneDisposables)
    const bark = matte('#7b5234', {}, sceneDisposables)
    const leaves = matte('#3f9c57', {}, sceneDisposables)
    for (const [x, z, size] of [[-1.55, -0.75, 1], [1.6, -0.55, 0.85], [-1.05, -1.35, 0.7]]) {
      const tree = new Group()
      tree.add(mesh(trunk, bark, [0, 0.25, 0]))
      tree.add(mesh(crown, leaves, [0, 0.95, 0]))
      tree.position.set(x, 0, z)
      tree.scale.setScalar(size)
      island.add(tree)
    }
    const petal = track(new SphereGeometry(0.06, 10, 8), sceneDisposables)
    const flowerColors = ['#ff8fab', '#ffd44d', '#ffffff', '#ff8664']
    for (let index = 0; index < 9; index += 1) {
      const angle = (index / 9) * Math.PI * 2 + 0.4
      const radius = 1.45 + (index % 3) * 0.22
      island.add(mesh(petal, matte(flowerColors[index % flowerColors.length], {}, sceneDisposables), [Math.cos(angle) * radius, 0.05, Math.sin(angle) * radius * 0.8]))
    }
    scene.add(island)
  }

  // Glow behind Guardian and Legend pets.
  const aura = new Sprite(track(new SpriteMaterial({ map: textures.glow, transparent: true, depthWrite: false, blending: AdditiveBlending }), sceneDisposables))
  aura.visible = false
  scene.add(aura)

  // The pet walks and turns inside the holder.
  const holder = new Group()
  scene.add(holder)

  let parts = null
  let appearance = null

  /** Build the whole pet for an appearance; returns its animated parts. */
  function buildPet({ species, coat, stage, hat, neck }) {
    const p = STAGES[stage] ?? STAGES[1]
    const kind = LOOKS[species] ? species : 'dog'
    const look = LOOKS[kind]
    const base = new Color(coat)
    const colors = {
      base: srgb(base),
      light: srgb(base.clone().lerp(new Color(CREAM), look.fur ? 0.86 : 0.55)),
      dark: srgb(base.clone().offsetHSL(0, 0.04, -0.17)),
      pink: srgb(PINK),
      pad: srgb(new Color(PINK).lerp(base, 0.25)),
    }
    furUniforms.furLength.value = 0.038 * p.scale

    const skin = (markings, { sideways = true, furScale = 1 } = {}) => {
      const map = track(paint(markings, sideways))
      const material = look.fur ? furMaterial(map, furUniforms, furScale) : new MeshPhysicalMaterial({ map, roughness: 0.4, clearcoat: 0.5, clearcoatRoughness: 0.3 })
      material.userData.fur = look.fur
      return track(material)
    }
    const blob = (material, position, scale, shape = 'ball') => {
      const smoothShape = shape === 'ball' ? 'smoothBall' : 'smoothEar'
      return mesh(shapes[material.userData.fur ? shape : smoothShape], material, position, scale)
    }

    const skins = {
      coat: skin(plain(colors.base)),
      light: skin(plain(colors.light)),
      dark: skin(plain(colors.dark)),
      head: skin(faceMarkings(look.face, colors)),
      body: skin(bellyMarkings(look.face, colors)),
      leg: skin(legMarkings(look.legs, colors)),
      paw: skin(pawMarkings(look.paws === 'light' ? colors.light : look.paws === 'dark' ? colors.dark : colors.base, colors)),
      muzzle: skin(plain(look.face === 'dragon' ? colors.base : colors.light), { furScale: 0.45 }),
    }

    const root = new Group()
    root.scale.setScalar(p.scale)

    // Measurements in the standing pose.
    const hipY = 0.36 * p.legs
    const bodyY = hipY + 0.14 * p.body
    const bodyR = [0.4 * p.body, 0.38 * p.body, 0.5 * p.body]
    const frontZ = 0.26 * p.body
    const backZ = -0.26 * p.body
    const legX = 0.2 * p.body

    // The torso hinges at the front shoulders, so sitting lowers the rump.
    const torso = new Group()
    torso.position.set(0, hipY, frontZ)
    root.add(torso)
    const frame = new Group()
    frame.position.set(0, -hipY, -frontZ)
    torso.add(frame)

    const body = new Group()
    body.position.set(0, bodyY, 0)
    body.add(blob(skins.body, [0, 0, 0], bodyR))
    frame.add(body)

    const legs = []
    for (const [x, z, front] of [[-legX, frontZ, true], [legX, frontZ, true], [-legX, backZ, false], [legX, backZ, false]]) {
      const leg = new Group()
      leg.position.set(x, hipY, z)
      leg.add(blob(skins.leg, [0, -hipY * 0.45, 0], [0.12, hipY * 0.55, 0.13]))
      leg.add(blob(skins.paw, [0, -hipY + 0.075, 0.035], [0.135, 0.085, 0.165]))
      if (!front) leg.add(blob(skins.coat, [Math.sign(x) * 0.04, -0.02, -0.02], [0.16, 0.19, 0.2]))
      frame.add(leg)
      legs.push({ group: leg, front, phase: (x < 0) === front ? 0 : Math.PI })
    }

    // Head, pivoting at the neck so it can nod and look around.
    const neckAt = new Vector3(0, bodyY + 0.3 * p.body, 0.28 * p.body)
    const headPivot = new Group()
    headPivot.position.copy(neckAt)
    frame.add(headPivot)
    const head = new Group()
    head.position.set(0, 0.36, 0.06)
    head.scale.setScalar(p.head)
    headPivot.add(head)
    head.add(blob(skins.head, [0, 0, 0], HEAD))

    // A point on the head for a unit direction, lifted along the surface normal.
    const onHead = (direction, lift = 0) => {
      const normal = new Vector3(direction[0] / HEAD[0], direction[1] / HEAD[1], direction[2] / HEAD[2]).normalize()
      const position = new Vector3(direction[0] * HEAD[0], direction[1] * HEAD[1], direction[2] * HEAD[2]).addScaledVector(normal, lift)
      return { position, normal }
    }
    const attach = (parent, direction, lift = 0, turn = 0.5) => {
      const { position, normal } = onHead(direction, lift)
      const group = new Group()
      group.position.copy(position)
      // Lean features towards the front so the face reads clearly.
      group.quaternion.setFromUnitVectors(FORWARD, normal.clone().lerp(FORWARD, turn).normalize())
      parent.add(group)
      return group
    }

    const eyeMaterial = track(new MeshPhysicalMaterial({ map: track(eyeTexture(look.eye, look.slit)), roughness: 0.1, clearcoat: 1, clearcoatRoughness: 0.03 }))
    const eyes = []
    for (const side of [-1, 1]) {
      const eye = attach(head, unit(side * 0.36, 0.05, 0.93), -0.025, 0.55)
      eye.add(mesh(shapes.eye, eyeMaterial, [0, 0, 0], [0.15, 0.165, 0.065]))
      eyes.push(eye)
    }

    const brows = []
    if (look.fur) {
      const browMaterial = matte('#2a2321')
      for (const side of [-1, 1]) {
        const brow = attach(head, unit(side * 0.34, 0.36, 0.87), 0.04, 0.4)
        const tilt = new Group()
        const stroke = mesh(shapes.brow, browMaterial)
        stroke.rotation.z = Math.PI / 2
        tilt.add(stroke)
        brow.add(tilt)
        brows.push({ tilt, side })
      }
    }

    // Snout, nose, and mouth.
    const snouts = {
      dog: { muzzle: [0.24, 0.16, 0.17], at: [0, -0.19, 0.42], nose: [0.085, 0.06, 0.055], noseAt: [0, -0.11, 0.6], mouth: [0, -0.205, 0.6], noseColor: NOSE },
      cat: { cheeks: true, nose: [0.05, 0.035, 0.03], noseAt: [0, -0.12, 0.545], mouth: [0, -0.2, 0.55], noseColor: '#ee8899' },
      leafbun: { cheeks: true, nose: [0.05, 0.035, 0.03], noseAt: [0, -0.12, 0.545], mouth: [0, -0.2, 0.55], noseColor: '#ee8899', teeth: true },
      sparkit: { cheeks: true, nose: [0.05, 0.036, 0.03], noseAt: [0, -0.12, 0.545], mouth: [0, -0.2, 0.55], noseColor: '#3a2a26' },
      emberfox: { muzzle: [0.2, 0.14, 0.24], at: [0, -0.21, 0.42], nose: [0.065, 0.048, 0.045], noseAt: [0, -0.16, 0.665], mouth: [0, -0.24, 0.62], noseColor: NOSE },
      tidalot: { muzzle: [0.29, 0.16, 0.18], at: [0, -0.2, 0.4], nose: [0.09, 0.055, 0.05], noseAt: [0, -0.12, 0.585], mouth: [0, -0.21, 0.585], noseColor: '#2a1f1c', whiskers: true },
      drakelet: { muzzle: [0.3, 0.19, 0.22], at: [0, -0.18, 0.36], nostrils: true, noseAt: [0, -0.1, 0.57], mouth: [0, -0.22, 0.57] },
    }[kind]

    if (snouts.muzzle) head.add(blob(skins.muzzle, snouts.at, snouts.muzzle))
    if (snouts.cheeks) {
      for (const side of [-1, 1]) head.add(blob(skins.muzzle, [side * 0.075, -0.2, 0.44], [0.11, 0.085, 0.09]))
    }
    if (snouts.nose) head.add(mesh(shapes.smoothBall, glossy(snouts.noseColor), snouts.noseAt, snouts.nose))
    if (snouts.nostrils) {
      for (const side of [-1, 1]) head.add(mesh(shapes.smoothBall, glossy('#2b2222'), [side * 0.07, snouts.noseAt[1], snouts.noseAt[2]], [0.022, 0.015, 0.012]))
    }

    const mouthAt = snouts.mouth
    const smile = new CatmullRomCurve3([
      new Vector3(-0.075, 0.012, -0.012),
      new Vector3(-0.038, -0.024, 0.004),
      new Vector3(0, 0.002, 0.012),
      new Vector3(0.038, -0.024, 0.004),
      new Vector3(0.075, 0.012, -0.012),
    ])
    const mouth = mesh(track(new TubeGeometry(smile, 24, 0.009, 6, false)), matte('#2b2222'), mouthAt)
    head.add(mouth)
    const tongue = mesh(shapes.smoothBall, glossy('#ff7b93', { clearcoat: 0.4 }), [mouthAt[0], mouthAt[1] - 0.04, mouthAt[2] - 0.01], [0.05, 0.035, 0.045])
    tongue.visible = false
    head.add(tongue)
    if (snouts.teeth) head.add(mesh(shapes.smoothBall, glossy('#ffffff'), [0, mouthAt[1] - 0.022, mouthAt[2] + 0.002], [0.03, 0.028, 0.012]))
    if (snouts.whiskers || kind === 'cat') {
      const whisker = track(new CylinderGeometry(0.005, 0.004, 0.3, 4))
      const whiskerMaterial = matte(kind === 'cat' ? '#f4efe8' : '#2c2421')
      for (const side of [-1, 1]) {
        for (const tilt of [-0.16, 0, 0.16]) {
          const item = mesh(whisker, whiskerMaterial, [side * 0.27, -0.17 + tilt * 0.12, 0.42])
          item.rotation.z = Math.PI / 2 + tilt * side
          item.rotation.y = side * -0.3
          head.add(item)
        }
      }
    }

    if (look.blush) {
      const blush = track(new MeshBasicMaterial({ color: CHEEK, transparent: true, opacity: 0.4, depthWrite: false }))
      for (const side of [-1, 1]) {
        const cheek = attach(head, unit(side * 0.6, -0.22, 0.77), 0.035, 0.2)
        cheek.add(mesh(shapes.smoothBall, blush, [0, 0, 0], [0.085, 0.05, 0.02]))
      }
    }

    // Ears (or horns), each on a pivot so it can twitch.
    const ears = []
    const extras = { halo: null, cape: null, wings: [], flame: null, flameGlow: null, glows: [], sprout: null, emitter: null, particle: null }
    const addEar = (side, direction, size, tilt, material, shape = 'ear') => {
      const { position } = onHead(unit(side * direction[0], direction[1], direction[2]), -0.05)
      const ear = new Group()
      ear.position.copy(position)
      ear.rotation.set(tilt[0], side * tilt[1], -side * tilt[2])
      ear.add(blob(material, [0, size[1] * 0.8, 0], size, shape))
      head.add(ear)
      ears.push({ group: ear, side, rest: ear.rotation.z })
      return ear
    }
    const earSkin = (inner, tip) => skin(earMarkings(inner, tip, colors), { sideways: false })

    if (kind === 'dog') {
      const material = earSkin(colors.light)
      for (const side of [-1, 1]) addEar(side, [0.5, 0.8, 0.02], [0.22, 0.25, 0.09], [-0.08, 0.15, 0.3], material)
    } else if (kind === 'cat') {
      const material = earSkin(colors.pink)
      for (const side of [-1, 1]) addEar(side, [0.6, 0.74, 0.08], [0.18, 0.25, 0.08], [-0.05, 0.2, 0.48], material)
    } else if (kind === 'leafbun') {
      const material = earSkin(srgb('#a8d98a'))
      for (const side of [-1, 1]) addEar(side, [0.3, 0.93, -0.05], [0.13, 0.5, 0.065], [-0.12, 0.1, side < 0 ? 0.2 : 0.38], material)
      // A sprout growing from the top of the head.
      const sprout = new Group()
      sprout.position.set(0.02, HEAD[1] - 0.02, 0.05)
      const green = matte('#4cae5b', { roughness: 0.55 })
      sprout.add(mesh(track(new CylinderGeometry(0.014, 0.02, 0.2, 8)), green, [0, 0.1, 0]))
      for (const side of [-1, 1]) {
        const leaf = mesh(shapes.smoothBall, green, [side * 0.09, 0.21, 0], [0.1, 0.022, 0.05])
        leaf.rotation.z = side * 0.45
        sprout.add(leaf)
      }
      head.add(sprout)
      extras.sprout = sprout
    } else if (kind === 'sparkit') {
      const material = earSkin(colors.light)
      const orbMaterial = glow('#7ff3ff')
      for (const side of [-1, 1]) {
        const ear = addEar(side, [0.48, 0.84, 0.0], [0.15, 0.3, 0.07], [-0.1, 0.1, 0.3], material)
        const orb = mesh(shapes.smoothBall, orbMaterial, [0, 0.58, 0], [0.05, 0.05, 0.05])
        ear.add(orb)
        const halo = new Sprite(track(new SpriteMaterial({ map: textures.glow, color: '#7ff3ff', transparent: true, depthWrite: false, blending: AdditiveBlending })))
        halo.scale.setScalar(0.32)
        halo.position.copy(orb.position)
        ear.add(halo)
        extras.glows.push(halo)
      }
      // A lightning mark on the forehead, glowing with solar power.
      const bolt = attach(head, unit(0, 0.52, 0.85), 0.045, 0)
      bolt.add(mesh(track(new ExtrudeGeometry(shapeFrom(BOLT), { depth: 0.04, bevelEnabled: false })), glow('#5fe8ff'), [0, 0, -0.02], [0.17, 0.17, 0.17]))
      extras.particle = 'spark'
    } else if (kind === 'emberfox') {
      const material = earSkin(colors.light, colors.dark)
      for (const side of [-1, 1]) addEar(side, [0.5, 0.82, 0.0], [0.23, 0.36, 0.085], [-0.08, 0.12, 0.32], material)
      extras.particle = 'ember'
    } else if (kind === 'tidalot') {
      for (const side of [-1, 1]) head.add(blob(skins.dark, [side * 0.46, 0.3, -0.05], [0.1, 0.09, 0.06]))
      // A little water fin along the top of the head.
      const fin = new Shape()
      fin.moveTo(-0.3, 0)
      fin.quadraticCurveTo(-0.15, 0.5, 0.25, 0.42)
      fin.quadraticCurveTo(0.05, 0.25, 0.3, 0)
      fin.closePath()
      const finMesh = mesh(track(new ExtrudeGeometry(fin, { depth: 0.03, bevelEnabled: true, bevelThickness: 0.015, bevelSize: 0.015, bevelSegments: 2 })), glossy('#7fd6f7', { transparent: true, opacity: 0.85 }), [0.015, HEAD[1] - 0.1, -0.05], [0.7, 0.7, 0.7])
      finMesh.rotation.y = Math.PI / 2
      head.add(finMesh)
      extras.particle = 'bubble'
    } else if (kind === 'drakelet') {
      const horn = matte('#f3e6c6', { roughness: 0.5 })
      for (const side of [-1, 1]) addEar(side, [0.38, 0.86, -0.25], [0.07, 0.2, 0.07], [-0.55, 0, 0.3], horn, 'smoothEar')
      const frill = skin(plain(colors.dark))
      for (const side of [-1, 1]) addEar(side, [0.66, 0.5, -0.1], [0.1, 0.18, 0.04], [0.1, -0.6, 1.0], frill)
    }

    // Tail: a chain of fluffy balls, pivoting where it meets the body.
    const tail = new Group()
    tail.position.set(0, bodyY + 0.1 * p.body, -bodyR[2] * 0.86)
    frame.add(tail)
    const chain = (points, radii, materialFor) => {
      points.forEach((point, index) => tail.add(blob(materialFor(index, points.length), point, Array.isArray(radii[index]) ? radii[index] : [radii[index], radii[index], radii[index]])))
    }
    const tipped = (tip) => (index, count) => (index === count - 1 ? tip : skins.coat)
    // A smooth run of overlapping balls along a curve, sized by radiusAt(0..1).
    const strand = (points, radiusAt, count, materialFor) => {
      const curve = new CatmullRomCurve3(points.map((point) => new Vector3(...point)))
      for (let index = 0; index < count; index += 1) {
        const t = index / (count - 1)
        const radius = radiusAt(t)
        tail.add(blob(materialFor(index, count), curve.getPoint(t).toArray(), [radius, radius, radius]))
      }
    }
    let tailUpright = 1
    if (kind === 'dog') {
      chain([[0, 0.06, -0.04], [0, 0.2, -0.13], [0, 0.36, -0.12], [0, 0.47, -0.02], [0, 0.49, 0.09]], [0.12, 0.14, 0.14, 0.13, 0.1], tipped(skins.light))
    } else if (kind === 'cat') {
      strand([[0, 0, -0.06], [0, 0.1, -0.25], [0, 0.35, -0.32], [0, 0.58, -0.25], [0.02, 0.69, -0.09]], () => 0.068, 16, (index, count) => (index >= count - 3 ? skins.dark : skins.coat))
    } else if (kind === 'leafbun') {
      chain([[0, 0.0, -0.05]], [0.14], () => skins.light)
    } else if (kind === 'sparkit') {
      strand([[0, 0.05, -0.08], [0, 0.26, -0.26], [0, 0.55, -0.32], [0, 0.82, -0.24], [0, 0.98, -0.06], [0, 1.02, 0.08]], (t) => 0.12 + 0.1 * Math.sin(Math.PI * Math.min(1, t * 1.1)), 14, (index, count) => (index >= count - 4 ? skins.light : skins.coat))
      extras.emitter = new Group()
      extras.emitter.position.set(0, 0.9, -0.2)
      tail.add(extras.emitter)
    } else if (kind === 'emberfox') {
      strand([[0, 0.02, -0.08], [0, 0.14, -0.27], [0, 0.3, -0.4], [0, 0.5, -0.46]], (t) => 0.11 + 0.09 * Math.sin(Math.PI * t * 0.85), 10, (index, count) => (index >= count - 2 ? skins.light : skins.coat))
      // A flame on the tip: teardrops of glowing orange around a yellow core.
      const flame = new Group()
      flame.position.set(0, 0.6, -0.46)
      flame.add(mesh(shapes.smoothEar, glow('#ff6a1a', { transparent: true, opacity: 0.85, depthWrite: false, blending: AdditiveBlending }), [0, 0.12, 0], [0.11, 0.19, 0.11]))
      flame.add(mesh(shapes.smoothEar, glow('#ffd36b'), [0, 0.08, 0], [0.06, 0.12, 0.06]))
      const flameGlow = new Sprite(track(new SpriteMaterial({ map: textures.glow, color: '#ff9a3c', transparent: true, depthWrite: false, blending: AdditiveBlending })))
      flameGlow.scale.setScalar(0.8)
      flame.add(flameGlow)
      tail.add(flame)
      extras.flame = flame
      extras.flameGlow = flameGlow
      extras.emitter = flame
      tailUpright = 0.5
    } else if (kind === 'tidalot') {
      chain([[0, -0.02, -0.06], [0, -0.12, -0.3]], [0.11, [0.15, 0.05, 0.3]], (index) => (index === 1 ? skins.dark : skins.coat))
      extras.emitter = head
      tailUpright = 0
    } else if (kind === 'drakelet') {
      strand([[0, -0.02, -0.08], [0, -0.14, -0.3], [0, -0.25, -0.5], [0, -0.26, -0.74]], (t) => 0.13 - 0.085 * t, 16, () => skins.coat)
      const spade = mesh(track(new ConeGeometry(0.09, 0.2, 4)), skin(plain(colors.dark)), [0, -0.26, -0.84])
      spade.rotation.x = -Math.PI / 2
      spade.scale.set(1, 1, 0.35)
      tail.add(spade)
      tailUpright = 0
      // Spines down the back, and little wings.
      const spine = track(new ConeGeometry(0.05, 0.13, 8))
      const spineMaterial = matte('#f3e6c6', { roughness: 0.5 })
      for (const [y, z] of [[0.36, 0.12], [0.37, -0.06], [0.33, -0.24], [0.24, -0.38]]) {
        const spike = mesh(spine, spineMaterial, [0, bodyY + y * p.body, z * p.body])
        spike.rotation.x = -0.3
        frame.add(spike)
      }
      const wingShape = new Shape()
      wingShape.moveTo(0, 0)
      wingShape.lineTo(0.15, 0.32)
      wingShape.lineTo(0.48, 0.42)
      wingShape.quadraticCurveTo(0.42, 0.24, 0.5, 0.14)
      wingShape.quadraticCurveTo(0.36, 0.12, 0.38, 0.0)
      wingShape.quadraticCurveTo(0.24, 0.04, 0.2, -0.08)
      wingShape.closePath()
      const wingGeometry = track(new ExtrudeGeometry(wingShape, { depth: 0.02, bevelEnabled: false }))
      const membrane = glossy(`#${base.clone().lerp(new Color(CREAM), 0.35).getHexString()}`, { side: DoubleSide, clearcoat: 0.3 })
      for (const side of [-1, 1]) {
        const wing = new Group()
        wing.position.set(side * 0.2 * p.body, bodyY + 0.28 * p.body, -0.04)
        const sheet = mesh(wingGeometry, membrane, [0, 0, 0], [side * 1.1, 1.1, 1.1])
        sheet.rotation.y = side * 0.5
        wing.add(sheet)
        frame.add(wing)
        extras.wings.push({ group: wing, side })
      }
    }

    if (stage >= 4) {
      // A mantle of leaves for Guardians, golden for Legends.
      const leafMaterial = stage >= 5 ? metal('#e8b923') : matte('#4caf63', { roughness: 0.5 })
      const mantle = new Group()
      mantle.position.copy(neckAt).add(new Vector3(0, -0.02, 0.02))
      mantle.rotation.x = 0.35
      for (let index = 0; index < 10; index += 1) {
        const angle = (index / 10) * Math.PI * 2
        const leaf = mesh(shapes.smoothBall, leafMaterial, [Math.sin(angle) * 0.34, 0, Math.cos(angle) * 0.3], [0.09, 0.03, 0.17])
        leaf.rotation.y = angle
        leaf.rotation.x = 0.5
        mantle.add(leaf)
      }
      frame.add(mantle)
    }

    addHat(hat, head, extras)
    addNeckwear(neck, frame, neckAt, bodyY, bodyR, p, extras)

    return { root, torso, body, head, headPivot, eyes, brows, ears, tail, tailUpright, legs, tongue, extras, kind, proportions: p }
  }

  function addHat(key, head, extras) {
    if (!key) return
    const hat = new Group()
    hat.scale.setScalar(1.18)
    head.add(hat)

    if (key === 'leaf_sprig') {
      hat.position.set(0.05, 0.43, 0)
      hat.rotation.z = -0.25
      hat.add(mesh(track(new CylinderGeometry(0.014, 0.018, 0.16, 6)), matte('#6b4f2a'), [0, 0.06, 0]))
      const green = matte('#43a85b', { roughness: 0.5 })
      const left = mesh(shapes.smoothBall, green, [-0.08, 0.15, 0], [0.1, 0.025, 0.05])
      left.rotation.z = 0.5
      const right = mesh(shapes.smoothBall, green, [0.08, 0.17, 0], [0.11, 0.025, 0.055])
      right.rotation.z = -0.5
      hat.add(left, right)
    } else if (key === 'flower_crown') {
      hat.position.set(0, 0.32, -0.02)
      hat.rotation.x = -0.15
      const ring = mesh(track(new TorusGeometry(0.33, 0.035, 8, 32)), matte('#4f9d55'))
      ring.rotation.x = Math.PI / 2
      hat.add(ring)
      const petal = track(new SphereGeometry(0.065, 12, 10))
      const colors = ['#ff8fab', '#ffd44d', '#ffffff', '#ff8664', '#c3a6ff']
      for (let index = 0; index < 8; index += 1) {
        const angle = (index / 8) * Math.PI * 2
        hat.add(mesh(petal, matte(colors[index % colors.length], { roughness: 0.55 }), [Math.sin(angle) * 0.33, 0.03, Math.cos(angle) * 0.33]))
      }
    } else if (key === 'straw_hat') {
      hat.position.set(0, 0.38, -0.02)
      hat.rotation.z = 0.12
      const straw = matte('#e7c36b', { roughness: 0.9 })
      hat.add(mesh(track(new CylinderGeometry(0.62, 0.62, 0.035, 36)), straw))
      hat.add(mesh(track(new CylinderGeometry(0.29, 0.33, 0.25, 28)), straw, [0, 0.13, 0]))
      hat.add(mesh(track(new CylinderGeometry(0.335, 0.335, 0.065, 28)), matte('#3f8f55'), [0, 0.05, 0]))
    } else if (key === 'ranger_cap') {
      hat.position.set(0, 0.22, 0)
      const khaki = matte('#6f7f3c')
      hat.add(mesh(track(new SphereGeometry(0.43, 28, 14, 0, Math.PI * 2, 0, Math.PI / 2)), khaki, [0, 0, 0], [1, 0.8, 1]))
      const bill = mesh(track(new CylinderGeometry(0.3, 0.3, 0.03, 24, 1, false, -Math.PI / 2, Math.PI)), khaki, [0, 0.02, 0.3])
      bill.rotation.x = 0.12
      hat.add(bill)
      hat.add(mesh(track(new SphereGeometry(0.055, 12, 10)), metal('#ffd44d'), [0, 0.2, 0.38], [1, 1, 0.4]))
    } else if (key === 'guardian_crown') {
      hat.position.set(0, 0.35, -0.02)
      const gold = metal('#e3b02c')
      const ring = mesh(track(new TorusGeometry(0.3, 0.04, 8, 32)), gold)
      ring.rotation.x = Math.PI / 2
      hat.add(ring)
      const spike = track(new ConeGeometry(0.06, 0.2, 10))
      const leafy = matte('#56b870', { roughness: 0.5 })
      for (let index = 0; index < 7; index += 1) {
        const angle = (index / 7) * Math.PI * 2
        hat.add(mesh(spike, index % 2 === 0 ? leafy : gold, [Math.sin(angle) * 0.3, 0.1, Math.cos(angle) * 0.3]))
      }
    } else if (key === 'legend_halo') {
      const halo = mesh(track(new TorusGeometry(0.3, 0.035, 10, 40)), glow('#ffd44d'), [0, 0.56, 0])
      halo.rotation.x = Math.PI / 2 - 0.25
      hat.add(halo)
      extras.halo = halo
    }
  }

  function addNeckwear(key, frame, neckAt, bodyY, bodyR, p, extras) {
    if (!key) return
    const anchor = new Group()
    anchor.position.copy(neckAt).add(new Vector3(0, -0.04, 0.02))
    // Collars sit lower at the throat than at the nape.
    anchor.rotation.x = 0.55
    anchor.scale.setScalar(p.body)
    frame.add(anchor)
    const collar = (color, thickness = 0.05) => {
      const ring = mesh(track(new TorusGeometry(0.33, thickness, 10, 32)), matte(color, { roughness: 0.6 }))
      ring.rotation.x = Math.PI / 2
      anchor.add(ring)
    }

    if (key === 'green_bandana') {
      collar('#2f9e5f', 0.045)
      const cloth = mesh(track(new ConeGeometry(0.26, 0.36, 3)), matte('#36b06b', { roughness: 0.8 }), [0, -0.08, 0.32], [1, 1, 0.3])
      cloth.rotation.set(Math.PI - 0.45, 0, 0)
      anchor.add(cloth)
    } else if (key === 'bell_collar') {
      collar('#d64545')
      anchor.add(mesh(track(new SphereGeometry(0.075, 16, 12)), metal('#f2c230'), [0, -0.09, 0.34]))
    } else if (key === 'knit_scarf') {
      collar('#2fa7a0', 0.085)
      const end = mesh(track(new CapsuleGeometry(0.06, 0.26, 4, 8)), matte('#f0ead8', { roughness: 0.9 }), [0.16, -0.2, 0.29], [1, 1, 0.5])
      end.rotation.z = 0.25
      anchor.add(end)
    } else if (key === 'bow_tie') {
      const bamboo = matte('#7fb069', { roughness: 0.5 })
      const wing = track(new ConeGeometry(0.1, 0.2, 4))
      const left = mesh(wing, bamboo, [-0.11, 0, 0.34])
      left.rotation.z = -Math.PI / 2
      const right = mesh(wing, bamboo, [0.11, 0, 0.34])
      right.rotation.z = Math.PI / 2
      anchor.add(left, right, mesh(track(new SphereGeometry(0.05, 12, 10)), matte('#c9a66b'), [0, 0, 0.35]))
    } else if (key === 'hero_cape') {
      collar('#f2c230', 0.04)
      // Draped over the back like a cloak: the top of a shell a little
      // larger than the body, hinged at the shoulders so it can flutter.
      const cape = new Group()
      cape.position.set(0, bodyY + bodyR[1] * 0.75, 0.2 * p.body)
      const shell = mesh(
        track(new SphereGeometry(1, 28, 14, 0, Math.PI * 2, 0, 1.05)),
        matte('#d33c32', { side: DoubleSide, roughness: 0.7 }),
        [0, -bodyR[1] * 0.78, -0.2 * p.body],
        [bodyR[0] * 1.2, bodyR[1] * 1.15, bodyR[2] * 1.2],
      )
      cape.add(shell)
      frame.add(cape)
      extras.cape = cape
    }
  }

  function clearPet() {
    if (!parts) return
    holder.remove(parts.root)
    petDisposables.forEach((item) => item.dispose())
    petDisposables = []
    parts = null
  }

  // Animation state.
  const pointer = new Vector2(0, 0)
  const look = new Vector2(0, 0)
  let reaction = null
  let blinkAt = 1.5
  let nextHop = 4
  let nextAmbient = 3
  const particles = []
  let dirty = true

  // Walking: either driven by the caller (setLocomotion) or, on the
  // island, by the pet's own wandering.
  const loco = { moving: false, facing: 1, speed: 1, carried: false, external: false }
  let walk = 0
  let sit = reducedMotion ? 1 : 0
  let stillSince = 0
  let yaw = 0.3
  let yawGoal = 0.3
  let turn = 0
  let stride = 0
  const wander = { target: null, restUntil: 2.5 }

  const SPEEDS = { happy: 0.55, okay: 0.45, hungry: 0.3, sad: 0.3 }

  function updateWander(now, dt) {
    if (!scenery || reducedMotion || loco.external) return
    if (reaction || drag) {
      wander.target = null
      wander.restUntil = Math.max(wander.restUntil, now + 3)
    }
    const facingCamera = Math.atan2(camera.position.x - holder.position.x, camera.position.z - holder.position.z) + turn
    if (!wander.target) {
      loco.moving = false
      yawGoal = facingCamera
      if (now > wander.restUntil && !reaction && !drag) {
        const angle = Math.random() * Math.PI * 2
        const radius = 0.4 + Math.random() * 0.75
        const next = new Vector2(Math.cos(angle) * radius * 1.2, Math.sin(angle) * radius * 0.75)
        if (next.distanceTo(new Vector2(holder.position.x, holder.position.z)) > 0.5) {
          wander.target = next
          turn = 0
        }
      }
      return
    }
    const dx = wander.target.x - holder.position.x
    const dz = wander.target.y - holder.position.z
    const distance = Math.hypot(dx, dz)
    if (distance < 0.04) {
      wander.target = null
      const lazy = appearance.mood === 'hungry' || appearance.mood === 'sad' ? 2 : 1
      wander.restUntil = now + (5 + Math.random() * 7) * lazy
      return
    }
    loco.moving = true
    loco.speed = SPEEDS[appearance.mood] ?? 0.45
    yawGoal = Math.atan2(dx, dz)
    if (Math.abs(angleDelta(yaw, yawGoal)) < 0.6) {
      const step = Math.min(distance, loco.speed * dt)
      holder.position.x += (dx / distance) * step
      holder.position.z += (dz / distance) * step
    }
  }

  const worldPoint = new Vector3()

  function spawn(kind, count, origin, spread = 0.6) {
    for (let index = 0; index < count; index += 1) {
      const material = new SpriteMaterial({ map: textures[kind], transparent: true, depthWrite: false })
      if (kind === 'spark' || kind === 'ember') material.blending = AdditiveBlending
      const sprite = new Sprite(material)
      const size = { heart: 0.22, bubble: 0.14, spark: 0.24, ember: 0.12 }[kind] ?? 0.18
      sprite.scale.setScalar(size)
      sprite.position.set(origin.x + (Math.random() - 0.5) * spread, origin.y + Math.random() * 0.3, origin.z + (Math.random() - 0.5) * spread * 0.5)
      scene.add(sprite)
      const rise = kind === 'bubble' ? 0.35 : kind === 'spark' ? 0.2 : 0.7
      particles.push({
        sprite,
        size,
        life: 0,
        ttl: (kind === 'spark' ? 0.45 : 1) + Math.random() * 0.6,
        velocity: new Vector3((Math.random() - 0.5) * (kind === 'spark' ? 1.4 : 0.6), rise + Math.random() * 0.5, (Math.random() - 0.5) * 0.3),
      })
    }
  }

  const above = (height) => worldPoint.set(holder.position.x, height * (parts?.proportions.scale ?? 1), holder.position.z + 0.3)

  // Food appears in front of the pet while it eats.
  let food = null
  function showFood(kind) {
    removeFood()
    food = new Group()
    food.position.set(0, 0, 0.95)
    const bowlMaterial = new MeshStandardMaterial({ color: '#4b8fd6', roughness: 0.4 })
    const bowlGeometry = new CylinderGeometry(0.24, 0.17, 0.12, 24)
    const berryGeometry = new SphereGeometry(0.06, 10, 8)
    const foodMaterials = ['#b03a6f', '#e2463a', '#7cc66f', '#ffb238'].map((color) => new MeshStandardMaterial({ color, roughness: 0.45 }))
    food.userData.disposables = [bowlMaterial, bowlGeometry, berryGeometry, ...foodMaterials]

    if (kind !== 'berries') food.add(mesh(bowlGeometry, bowlMaterial, [0, 0.06, 0]))
    const count = kind === 'berries' ? 5 : kind === 'eco_feast' ? 10 : 7
    for (let index = 0; index < count; index += 1) {
      const angle = (index / count) * Math.PI * 2
      const radius = index === 0 ? 0 : 0.11
      food.add(mesh(berryGeometry, foodMaterials[kind === 'berries' ? index % 2 : index % foodMaterials.length], [Math.cos(angle) * radius, kind === 'berries' ? 0.06 : 0.15, Math.sin(angle) * radius]))
    }
    holder.add(food)
  }
  function removeFood() {
    if (!food) return
    holder.remove(food)
    food.userData.disposables.forEach((item) => item.dispose())
    food = null
  }

  /** Start a reaction: boop, play, eat, evolve, cheer, or outfit. */
  function react(kind, detail) {
    if (!parts) return
    const durations = { boop: 0.7, play: 1.5, eat: 1.9, evolve: 2.4, cheer: 1.6, outfit: 1.1 }
    reaction = { kind, start: performance.now() / 1000, duration: durations[kind] ?? 1 }
    dirty = true
    if (kind === 'eat') showFood(detail)
    if (kind === 'boop' || kind === 'play') spawn('heart', kind === 'play' ? 5 : 2, above(1.9))
    if (kind === 'evolve') spawn('sparkle', 16, above(1.2))
    if (kind === 'cheer' || kind === 'outfit') spawn('sparkle', 7, above(1.9))
  }

  function animate(now, dt) {
    if (!parts) return
    const { root, torso, body, headPivot, eyes, brows, ears, tail, tailUpright, legs, tongue, extras, kind, proportions } = parts
    const mood = appearance.mood
    const motion = reducedMotion ? 0 : 1
    const energy = mood === 'happy' ? 1.4 : mood === 'hungry' || mood === 'sad' ? 0.45 : 1
    const down = mood === 'hungry' || mood === 'sad'

    updateWander(now, dt)

    // Blend between standing, walking, sitting, and being carried.
    const moving = motion && loco.moving && !loco.carried
    if (moving || loco.carried) stillSince = now
    const standing = reaction && ['play', 'evolve', 'outfit'].includes(reaction.kind)
    walk = approach(walk, moving ? 1 : 0, dt * 6)
    sit = reducedMotion ? 1 : approach(sit, !moving && !loco.carried && !standing && now - stillSince > 0.6 ? 1 : 0, dt * (sit > 0.5 ? 4 : 3))
    if (loco.external) yawGoal = (moving ? 1.3 : 0.35) * loco.facing
    yaw += angleDelta(yaw, yawGoal) * Math.min(1, dt * (drag ? 20 : 5))
    holder.rotation.y = yaw
    stride += dt * (6 + loco.speed * 9) * walk

    // Legs: a trot while walking, folded haunches while sitting, a dangle while carried.
    for (const leg of legs) {
      let swing = Math.sin(stride + leg.phase) * 0.6 * walk
      if (loco.carried) swing = Math.sin(now * 7 + leg.phase) * 0.35 * motion
      const folded = leg.front ? SIT * sit : -0.8 * sit
      leg.group.rotation.x = swing * (1 - sit) + folded
    }
    torso.rotation.x = -SIT * sit

    // Idle: breathing, tail, ears, and a glance towards the pointer.
    body.scale.y = 1 + Math.sin(now * 2.2) * 0.025 * motion
    const wagSpeed = kind === 'cat' ? 1.6 : (kind === 'dog' ? 9 : 5) * energy
    const wagSize = kind === 'cat' ? 0.22 : (kind === 'dog' ? 0.45 : 0.3) * energy
    const wag = Math.sin(now * wagSpeed) * wagSize * motion
    tail.rotation.z = wag * tailUpright
    tail.rotation.y = wag * (1 - tailUpright)
    tail.rotation.x = down ? 0.5 : 0
    look.lerp(pointer, reducedMotion ? 1 : 0.08)
    const gaze = 1 - walk * 0.7
    const droop = down ? 0.18 : 0
    headPivot.rotation.y = look.x * 0.5 * motion * gaze
    headPivot.rotation.x = -look.y * 0.22 * motion * gaze + droop + SIT * 0.9 * sit + Math.sin(stride * 2) * 0.04 * walk
    headPivot.rotation.z = Math.sin(now * 0.9) * 0.05 * motion
    for (const ear of ears) {
      const twitch = Math.sin(now * 3 + ear.side) * 0.04 * motion
      // Droopy when hungry or sad, perked up while walking.
      ear.group.rotation.z = ear.rest - ear.side * droop * 0.8 + twitch + ear.side * walk * 0.06
    }
    for (const brow of brows) brow.tilt.rotation.z = -brow.side * (down ? 0.42 : 0.14)
    tongue.visible = mood === 'happy' && ['dog', 'emberfox', 'tidalot'].includes(kind)

    // Blink every few seconds; sad pets keep their eyes half closed.
    let lid = mood === 'sad' ? 0.6 : 1
    if (now > blinkAt) {
      const t = (now - blinkAt) / 0.16
      if (t >= 1) blinkAt = now + 2.5 + Math.random() * 3
      else lid *= 1 - Math.sin(Math.PI * t) * 0.92
    }
    for (const eye of eyes) eye.scale.y = lid

    let lift = Math.abs(Math.sin(stride)) * 0.04 * walk
    let spin = 0
    let squash = 1
    let nod = 0

    // Happy pets hop on their own now and then.
    if (motion && mood === 'happy' && !reaction && walk < 0.1 && !loco.carried && now > nextHop) {
      const t = (now - nextHop) / 0.5
      if (t >= 1) nextHop = now + 5 + Math.random() * 5
      else lift = hop(t) * 0.14
    }

    if (reaction) {
      const t = (now - reaction.start) / reaction.duration
      if (t >= 1) {
        if (reaction.kind === 'eat') removeFood()
        reaction = null
      } else if (reaction.kind === 'boop') {
        squash = 1 - Math.sin(Math.PI * t) * 0.12
        lift = hop(t) * 0.08
      } else if (reaction.kind === 'play') {
        lift = Math.abs(Math.sin(t * Math.PI * 2)) * 0.45
        spin = easeOut(t) * Math.PI * 2
      } else if (reaction.kind === 'eat') {
        nod = Math.max(0, Math.sin(t * Math.PI * 6)) * 0.45
        if (food) food.scale.setScalar(Math.max(0.01, 1 - Math.max(0, t - 0.2) / 0.7))
      } else if (reaction.kind === 'evolve') {
        spin = easeOut(t) * Math.PI * 6
        lift = hop(t) * 0.7
        squash = 1 + Math.sin(t * Math.PI * 4) * 0.08
      } else if (reaction.kind === 'cheer') {
        lift = Math.abs(Math.sin(t * Math.PI * 3)) * 0.3
      } else if (reaction.kind === 'outfit') {
        spin = easeOut(t) * Math.PI * 2
        lift = hop(t) * 0.15
      }
    }

    root.position.y = lift
    root.rotation.y = spin
    root.rotation.z = loco.carried ? Math.sin(now * 3) * 0.12 * motion : Math.sin(stride) * 0.035 * walk
    root.scale.y = proportions.scale * squash
    headPivot.rotation.x += nod
    shadow.position.x = holder.position.x
    shadow.position.z = holder.position.z + 0.05
    shadow.scale.setScalar(proportions.scale * (1 - Math.min(lift, 0.6) * 0.35))
    aura.position.set(holder.position.x, 1.1 * proportions.scale, holder.position.z - 0.6)

    if (extras.halo) {
      extras.halo.position.y = 0.56 + Math.sin(now * 2) * 0.03 * motion
      extras.halo.rotation.z = now * 0.8 * motion
    }
    if (extras.cape) extras.cape.rotation.x = Math.sin(now * 2.4) * 0.05 * motion - walk * 0.15
    if (extras.sprout) extras.sprout.rotation.z = Math.sin(now * 1.7) * 0.12 * motion
    for (const wing of extras.wings) wing.group.rotation.z = wing.side * (0.35 + Math.sin(now * (walk > 0.5 ? 10 : 2.5)) * 0.28 * motion)
    if (extras.flame) {
      const flicker = 1 + (Math.sin(now * 17) * 0.08 + Math.sin(now * 29) * 0.05) * motion
      extras.flame.scale.set(1 / flicker, flicker, 1 / flicker)
      extras.flameGlow.material.opacity = 0.6 + Math.sin(now * 11) * 0.15 * motion
    }
    for (const halo of extras.glows) halo.material.opacity = 0.65 + Math.sin(now * 6) * 0.3 * motion
    if (aura.visible) aura.material.opacity = 0.75 + Math.sin(now * 1.5) * 0.15 * motion

    // Sparks, embers, or bubbles now and then.
    if (motion && extras.particle && now > nextAmbient) {
      nextAmbient = now + 1.6 + Math.random() * 2.4
      extras.emitter.getWorldPosition(worldPoint)
      if (extras.particle === 'bubble') worldPoint.y += 0.4
      spawn(extras.particle, extras.particle === 'ember' ? 3 : 2, worldPoint, 0.3)
    }
  }

  function stepParticles(dt) {
    for (let index = particles.length - 1; index >= 0; index -= 1) {
      const particle = particles[index]
      particle.life += dt
      particle.sprite.position.addScaledVector(particle.velocity, dt)
      const remaining = 1 - particle.life / particle.ttl
      particle.sprite.material.opacity = Math.max(0, remaining)
      particle.sprite.scale.setScalar(particle.size * (0.6 + 0.4 * Math.min(1, particle.life * 4)))
      if (remaining <= 0) {
        scene.remove(particle.sprite)
        particle.sprite.material.dispose()
        particles.splice(index, 1)
      }
    }
  }

  // Pointer: the pet watches it anywhere on the page; on the pet page it
  // can also be turned by dragging and booped.
  const raycaster = new Raycaster()
  let drag = null
  const onWindowPointer = (event) => {
    const rect = canvas.getBoundingClientRect()
    const x = (event.clientX - (rect.left + rect.width / 2)) / Math.max(window.innerWidth / 2, 1)
    const y = (event.clientY - (rect.top + rect.height / 2)) / Math.max(window.innerHeight / 2, 1)
    pointer.set(MathUtils.clamp(x, -1, 1), MathUtils.clamp(y, -1, 1))
    if (drag) {
      turn = drag.turn + (event.clientX - drag.x) * 0.012
      drag.moved = drag.moved || Math.abs(event.clientX - drag.x) > 6
      dirty = true
    }
  }
  const onPointerDown = (event) => {
    if (!interactive) return
    drag = { x: event.clientX, turn, moved: false }
  }
  const onPointerUp = (event) => {
    if (!drag) return
    const wasClick = !drag.moved
    drag = null
    if (!wasClick || !parts) return
    const rect = canvas.getBoundingClientRect()
    raycaster.setFromCamera(new Vector2(((event.clientX - rect.left) / rect.width) * 2 - 1, -((event.clientY - rect.top) / rect.height) * 2 + 1), camera)
    if (raycaster.intersectObject(parts.root, true).length > 0) {
      react('boop')
      onBoop?.()
    }
  }
  window.addEventListener('pointermove', onWindowPointer, { passive: true })
  canvas.addEventListener('pointerdown', onPointerDown)
  window.addEventListener('pointerup', onPointerUp)

  function resize() {
    const width = canvas.clientWidth || 1
    const height = canvas.clientHeight || 1
    renderer.setSize(width, height, false)
    camera.aspect = width / height
    // Keep the whole island in view on narrow screens.
    camera.fov = scenery && camera.aspect < 1 ? 30 / Math.max(camera.aspect, 0.6) : 30
    camera.updateProjectionMatrix()
    dirty = true
  }

  let frame = 0
  let active = true
  let last = performance.now() / 1000
  let lastRender = 0
  const minFrameGap = 1 / maxFps

  function tick() {
    frame = requestAnimationFrame(tick)
    const now = performance.now() / 1000
    if (!active || now - lastRender < minFrameGap - 0.002) return
    const dt = Math.min(0.1, now - last)
    last = now

    // With reduced motion, only draw when something changed or a reaction runs.
    if (reducedMotion && !dirty && !reaction && particles.length === 0) return
    lastRender = now
    animate(now, dt)
    stepParticles(dt)
    renderer.render(scene, camera)
    dirty = false
  }

  resize()
  frame = requestAnimationFrame(tick)

  return {
    setAppearance(next) {
      const rebuild = !appearance || ['species', 'coat', 'stage', 'hat', 'neck'].some((key) => appearance[key] !== next[key])
      appearance = { ...next }
      if (rebuild) {
        clearPet()
        parts = buildPet(appearance)
        holder.add(parts.root)
        aura.visible = appearance.stage >= 4
        aura.scale.setScalar(appearance.stage >= 5 ? 3.6 : 2.8)
        // Without the island the camera follows the pet's size, so a baby
        // fills a small companion frame as well as a legend does.
        if (!scenery) {
          const size = (STAGES[appearance.stage] ?? STAGES[1]).scale
          target.set(0, 0.95 * size, 0)
          camera.position.set(0, 1.5 * size, 5.6 * size)
          camera.lookAt(target)
        }
      }
      dirty = true
    },
    react,
    resize,
    /**
     * Walk the pet from outside: moving or not, facing left (-1) or right
     * (1), speed (about 0.3-1), and whether it is being carried.
     */
    setLocomotion(next) {
      Object.assign(loco, next, { external: true })
      dirty = true
    },
    setActive(value) {
      active = value
      last = performance.now() / 1000
      dirty = true
    },
    dispose() {
      cancelAnimationFrame(frame)
      window.removeEventListener('pointermove', onWindowPointer)
      canvas.removeEventListener('pointerdown', onPointerDown)
      window.removeEventListener('pointerup', onPointerUp)
      removeFood()
      clearPet()
      particles.forEach((particle) => particle.sprite.material.dispose())
      sceneDisposables.forEach((item) => item.dispose())
      Object.values(textures).forEach((texture) => texture.dispose())
      renderer.dispose()
      renderer.forceContextLoss()
    },
  }
}
