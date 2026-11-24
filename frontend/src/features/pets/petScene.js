import {
  AdditiveBlending,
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
  Group,
  HemisphereLight,
  MathUtils,
  Mesh,
  MeshBasicMaterial,
  MeshToonMaterial,
  NearestFilter,
  PerspectiveCamera,
  Raycaster,
  RedFormat,
  Scene,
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

/**
 * The 3D eco pet: a toon-shaded dog or cat built from simple shapes, so it
 * needs no model files. Each life stage changes its proportions and adds
 * flourishes; outfits attach to its head and neck. The pet breathes, wags,
 * blinks, and watches the pointer, and reacts to being fed, played with,
 * evolved, or booped.
 *
 * createPetScene() throws when the browser cannot create a WebGL context;
 * the caller shows a flat portrait instead.
 */

const EYE = '#2a211d'
const PINK = '#f4a6b4'
const CHEEK = '#ff9db0'
const CREAM = '#fff6e8'

/** Proportions per life stage (1 baby ... 5 legend). */
const STAGES = {
  1: { scale: 0.74, head: 1.16, body: 0.84, legs: 0.78 },
  2: { scale: 0.86, head: 1.07, body: 0.92, legs: 0.9 },
  3: { scale: 1, head: 1, body: 1, legs: 1 },
  4: { scale: 1.05, head: 1, body: 1.03, legs: 1.04 },
  5: { scale: 1.1, head: 1, body: 1.05, legs: 1.06 },
}

/** Three-step shading ramp shared by every toon material. */
function toonRamp() {
  const texture = new DataTexture(new Uint8Array([110, 185, 255]), 3, 1, RedFormat)
  texture.minFilter = NearestFilter
  texture.magFilter = NearestFilter
  texture.needsUpdate = true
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

/** Heart, sparkle, and glow sprites for reactions. */
function particleTexture(kind) {
  const canvas = document.createElement('canvas')
  canvas.width = 64
  canvas.height = 64
  const context = canvas.getContext('2d')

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
    context.fillStyle = '#ffd44d'
    context.beginPath()
    for (let point = 0; point < 8; point += 1) {
      const radius = point % 2 === 0 ? 30 : 9
      const angle = (point / 8) * Math.PI * 2 - Math.PI / 2
      context.lineTo(32 + Math.cos(angle) * radius, 32 + Math.sin(angle) * radius)
    }
    context.closePath()
    context.fill()
  } else {
    const gradient = context.createRadialGradient(32, 32, 0, 32, 32, 32)
    gradient.addColorStop(0, 'rgba(255, 236, 160, 0.9)')
    gradient.addColorStop(0.45, 'rgba(255, 210, 90, 0.35)')
    gradient.addColorStop(1, 'rgba(255, 200, 80, 0)')
    context.fillStyle = gradient
    context.fillRect(0, 0, 64, 64)
  }

  const texture = new CanvasTexture(canvas)
  texture.colorSpace = SRGBColorSpace
  return texture
}

const easeOut = (t) => 1 - (1 - t) ** 3
const hop = (t) => Math.sin(Math.PI * Math.min(1, Math.max(0, t)))

export function createPetScene(canvas, { interactive = false, scenery = false, reducedMotion = false, maxFps = 60, onBoop } = {}) {
  const renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'low-power' })
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2))
  renderer.outputColorSpace = SRGBColorSpace

  const scene = new Scene()
  const camera = new PerspectiveCamera(30, 1, 0.1, 50)
  const target = new Vector3(0, scenery ? 0.85 : 1.15, 0)
  camera.position.set(0, scenery ? 2.6 : 1.65, scenery ? 8.4 : 5.6)
  camera.lookAt(target)

  scene.add(new HemisphereLight('#ffffff', '#9ec79a', 1.5))
  const sun = new DirectionalLight('#ffffff', 2.1)
  sun.position.set(3, 5, 4)
  scene.add(sun)
  const rim = new DirectionalLight('#cfe9ff', 0.7)
  rim.position.set(-4, 3, -3)
  scene.add(rim)

  // Owned resources, released in dispose(). Pet parts are tracked
  // separately because they are rebuilt whenever the appearance changes.
  const ramp = toonRamp()
  const textures = { blob: blobTexture(), heart: particleTexture('heart'), sparkle: particleTexture('sparkle'), glow: particleTexture('glow') }
  const sceneDisposables = []
  let petDisposables = []

  const toon = (color, extra = {}, list = petDisposables) => {
    const material = new MeshToonMaterial({ color: new Color(color), gradientMap: ramp, ...extra })
    list.push(material)
    return material
  }
  const geometry = (instance, list = petDisposables) => {
    list.push(instance)
    return instance
  }
  const mesh = (geometryInstance, material, position = [0, 0, 0], scale = [1, 1, 1]) => {
    const item = new Mesh(geometryInstance, material)
    item.position.set(...position)
    item.scale.set(...scale)
    return item
  }

  // Ground: a soft shadow, and on the pet page a small grassy island.
  const shadow = mesh(geometry(new CircleGeometry(0.85, 32), sceneDisposables), new MeshBasicMaterial({ map: textures.blob, transparent: true, depthWrite: false }), [0, 0.012, 0.05])
  sceneDisposables.push(shadow.material)
  shadow.rotation.x = -Math.PI / 2
  scene.add(shadow)

  if (scenery) {
    const island = new Group()
    island.add(mesh(geometry(new CylinderGeometry(2.3, 2.05, 0.32, 48), sceneDisposables), toon('#7cc66f', {}, sceneDisposables), [0, -0.16, 0]))
    island.add(mesh(geometry(new CylinderGeometry(2.04, 1.5, 0.55, 48), sceneDisposables), toon('#9a6b45', {}, sceneDisposables), [0, -0.59, 0]))
    const trunk = geometry(new CylinderGeometry(0.07, 0.1, 0.5, 10), sceneDisposables)
    const crown = geometry(new ConeGeometry(0.42, 1.0, 12), sceneDisposables)
    const bark = toon('#7b5234', {}, sceneDisposables)
    const leaves = toon('#3f9c57', {}, sceneDisposables)
    for (const [x, z, size] of [[-1.55, -0.75, 1], [1.6, -0.55, 0.85], [-1.05, -1.35, 0.7]]) {
      const tree = new Group()
      tree.add(mesh(trunk, bark, [0, 0.25, 0]))
      tree.add(mesh(crown, leaves, [0, 0.95, 0]))
      tree.position.set(x, 0, z)
      tree.scale.setScalar(size)
      island.add(tree)
    }
    const petal = geometry(new SphereGeometry(0.06, 10, 8), sceneDisposables)
    const flowerColors = ['#ff8fab', '#ffd44d', '#ffffff', '#ff8664']
    for (let index = 0; index < 9; index += 1) {
      const angle = (index / 9) * Math.PI * 2 + 0.4
      const radius = 1.25 + (index % 3) * 0.25
      island.add(mesh(petal, toon(flowerColors[index % flowerColors.length], {}, sceneDisposables), [Math.cos(angle) * radius, 0.05, Math.sin(angle) * radius * 0.8]))
    }
    scene.add(island)
  }

  // Glow behind Guardian and Legend pets.
  const aura = new Sprite(new SpriteMaterial({ map: textures.glow, transparent: true, depthWrite: false, blending: AdditiveBlending }))
  sceneDisposables.push(aura.material)
  aura.position.set(0, 1.1, -0.6)
  aura.visible = false
  scene.add(aura)

  const holder = new Group()
  holder.rotation.y = 0.35
  scene.add(holder)

  let parts = null
  let appearance = null

  /** Build the whole pet for an appearance; returns its animated parts. */
  function buildPet({ species, coat, stage, hat, neck }) {
    const proportions = STAGES[stage] ?? STAGES[1]
    const isCat = species === 'cat'
    const base = new Color(coat)
    const dark = base.clone().offsetHSL(0, 0.02, -0.14)
    const light = base.clone().lerp(new Color(CREAM), 0.72)
    const fur = toon(base)
    const furDark = toon(dark)
    const furLight = toon(light)
    const eyeMaterial = toon(EYE)
    const white = new MeshBasicMaterial({ color: '#ffffff' })
    petDisposables.push(white)
    const ball = geometry(new SphereGeometry(1, 32, 24))

    const root = new Group()
    root.scale.setScalar(proportions.scale)

    const body = new Group()
    body.position.set(0, 0.75 * proportions.legs, 0)
    body.scale.setScalar(proportions.body)
    body.add(mesh(ball, fur, [0, 0, 0], [0.56, 0.5, 0.7]))
    body.add(mesh(ball, furLight, [0, -0.06, 0.24], [0.42, 0.4, 0.48]))
    root.add(body)

    const legGeometry = geometry(new CapsuleGeometry(0.12, 0.3, 6, 12))
    const legs = []
    for (const [x, z] of [[-0.27, 0.36], [0.27, 0.36], [-0.27, -0.34], [0.27, -0.34]]) {
      const leg = new Group()
      leg.position.set(x, 0.42 * proportions.legs, z)
      leg.add(mesh(legGeometry, fur, [0, -0.15 * proportions.legs, 0], [1, proportions.legs, 1]))
      leg.add(mesh(ball, furLight, [0, -0.36 * proportions.legs + 0.02, 0.04], [0.14, 0.08, 0.17]))
      root.add(leg)
      legs.push(leg)
    }

    // Head, pivoting at the neck so it can nod and look around.
    const neckY = body.position.y + 0.42 * proportions.body
    const headPivot = new Group()
    headPivot.position.set(0, neckY, 0.42 * proportions.body)
    root.add(headPivot)
    const head = new Group()
    head.position.set(0, 0.32, 0.12)
    head.scale.setScalar(proportions.head)
    headPivot.add(head)
    head.add(mesh(ball, fur, [0, 0, 0], [0.5, 0.46, 0.46]))

    if (isCat) {
      head.add(mesh(ball, furLight, [-0.075, -0.13, 0.39], [0.11, 0.09, 0.08]))
      head.add(mesh(ball, furLight, [0.075, -0.13, 0.39], [0.11, 0.09, 0.08]))
      head.add(mesh(ball, toon('#f08a9a'), [0, -0.07, 0.44], [0.045, 0.035, 0.03]))
      const whisker = geometry(new CylinderGeometry(0.006, 0.006, 0.34, 4))
      const whiskerMaterial = toon('#5b524c')
      for (const side of [-1, 1]) {
        for (const tilt of [-0.18, 0, 0.18]) {
          const item = mesh(whisker, whiskerMaterial, [side * 0.27, -0.12 + tilt * 0.12, 0.36])
          item.rotation.z = Math.PI / 2 + tilt * side
          item.rotation.y = side * -0.25
          head.add(item)
        }
      }
    } else {
      head.add(mesh(ball, furLight, [0, -0.13, 0.33], [0.25, 0.19, 0.24]))
      head.add(mesh(ball, toon('#3a2a26'), [0, -0.05, 0.56], [0.09, 0.068, 0.06]))
    }

    const tongue = mesh(ball, toon('#ff7b93'), [0, -0.27, isCat ? 0.38 : 0.47], [0.07, 0.035, 0.07])
    tongue.visible = false
    head.add(tongue)

    const eyes = new Group()
    for (const side of [-1, 1]) {
      const eye = new Group()
      eye.position.set(side * 0.17, 0.05, 0.4)
      eye.add(mesh(ball, eyeMaterial, [0, 0, 0], [0.075, 0.09, 0.05]))
      eye.add(mesh(ball, white, [0.025, 0.035, 0.035], [0.025, 0.025, 0.02]))
      eyes.add(eye)
    }
    head.add(eyes)
    const cheekMaterial = toon(CHEEK, { transparent: true, opacity: 0.75 })
    head.add(mesh(ball, cheekMaterial, [-0.29, -0.1, 0.32], [0.07, 0.045, 0.03]))
    head.add(mesh(ball, cheekMaterial, [0.29, -0.1, 0.32], [0.07, 0.045, 0.03]))

    const ears = []
    for (const side of [-1, 1]) {
      const ear = new Group()
      if (isCat) {
        ear.position.set(side * 0.26, 0.34, -0.02)
        ear.rotation.z = -side * 0.32
        ear.add(mesh(geometry(new ConeGeometry(0.15, 0.32, 16)), fur, [0, 0.12, 0]))
        ear.add(mesh(geometry(new ConeGeometry(0.09, 0.2, 16)), toon(PINK), [0, 0.1, 0.05]))
      } else {
        ear.position.set(side * 0.36, 0.26, -0.02)
        ear.rotation.z = side * 0.42
        ear.add(mesh(ball, furDark, [side * 0.02, -0.2, 0], [0.12, 0.25, 0.07]))
      }
      head.add(ear)
      ears.push({ group: ear, side, rest: ear.rotation.z })
    }

    // Tail, pivoting where it meets the body.
    const tail = new Group()
    tail.position.set(0, body.position.y + 0.12, -0.62 * proportions.body)
    if (isCat) {
      const curve = new CatmullRomCurve3([new Vector3(0, 0, 0), new Vector3(0, 0.18, -0.2), new Vector3(0, 0.5, -0.3), new Vector3(0.06, 0.78, -0.18), new Vector3(0.14, 0.88, -0.02)])
      tail.add(new Mesh(geometry(new TubeGeometry(curve, 24, 0.055, 10, false)), fur))
      tail.add(mesh(ball, furDark, [0.14, 0.88, -0.02], [0.065, 0.065, 0.065]))
    } else {
      const wagger = mesh(geometry(new CapsuleGeometry(0.075, 0.32, 6, 10)), fur, [0, 0.2, -0.1])
      wagger.rotation.x = -0.75
      tail.add(wagger)
      tail.add(mesh(ball, furLight, [0, 0.39, -0.28], [0.085, 0.085, 0.085]))
    }
    root.add(tail)

    const extras = { halo: null, cape: null, sparkles: [] }
    if (stage >= 4) {
      // A mantle of leaves for Guardians, golden for Legends.
      const leafGeometry = geometry(new SphereGeometry(1, 12, 8))
      const leafMaterial = toon(stage >= 5 ? '#e8b923' : '#4caf63')
      const mantle = new Group()
      mantle.position.set(0, neckY - 0.02, 0.32 * proportions.body)
      for (let index = 0; index < 9; index += 1) {
        const angle = (index / 9) * Math.PI * 2
        const leaf = mesh(leafGeometry, leafMaterial, [Math.sin(angle) * 0.32, 0, Math.cos(angle) * 0.28], [0.09, 0.03, 0.17])
        leaf.rotation.y = angle
        leaf.rotation.x = 0.5
        mantle.add(leaf)
      }
      root.add(mantle)
    }

    addHat(hat, head, extras)
    addNeckwear(neck, root, neckY, proportions, extras)

    return { root, body, head, headPivot, eyes, ears, tail, legs, tongue, extras, isCat, proportions }
  }

  function addHat(key, head, extras) {
    if (!key) return
    const hat = new Group()
    head.add(hat)

    if (key === 'leaf_sprig') {
      hat.position.set(0.05, 0.43, 0)
      hat.rotation.z = -0.25
      hat.add(mesh(geometry(new CylinderGeometry(0.014, 0.018, 0.16, 6)), toon('#6b4f2a'), [0, 0.06, 0]))
      const leaf = geometry(new SphereGeometry(1, 12, 8))
      const green = toon('#43a85b')
      const left = mesh(leaf, green, [-0.08, 0.15, 0], [0.1, 0.025, 0.05])
      left.rotation.z = 0.5
      const right = mesh(leaf, green, [0.08, 0.17, 0], [0.11, 0.025, 0.055])
      right.rotation.z = -0.5
      hat.add(left, right)
    } else if (key === 'flower_crown') {
      hat.position.set(0, 0.3, -0.02)
      hat.rotation.x = -0.15
      const ring = mesh(geometry(new TorusGeometry(0.33, 0.035, 8, 32)), toon('#4f9d55'))
      ring.rotation.x = Math.PI / 2
      hat.add(ring)
      const petal = geometry(new SphereGeometry(0.065, 12, 10))
      const colors = ['#ff8fab', '#ffd44d', '#ffffff', '#ff8664', '#c3a6ff']
      for (let index = 0; index < 8; index += 1) {
        const angle = (index / 8) * Math.PI * 2
        hat.add(mesh(petal, toon(colors[index % colors.length]), [Math.sin(angle) * 0.33, 0.03, Math.cos(angle) * 0.33]))
      }
    } else if (key === 'straw_hat') {
      hat.position.set(0, 0.36, -0.02)
      hat.rotation.z = 0.12
      const straw = toon('#e7c36b')
      hat.add(mesh(geometry(new CylinderGeometry(0.62, 0.62, 0.035, 36)), straw))
      hat.add(mesh(geometry(new CylinderGeometry(0.29, 0.33, 0.25, 28)), straw, [0, 0.13, 0]))
      hat.add(mesh(geometry(new CylinderGeometry(0.335, 0.335, 0.065, 28)), toon('#3f8f55'), [0, 0.05, 0]))
    } else if (key === 'ranger_cap') {
      hat.position.set(0, 0.2, 0)
      const khaki = toon('#6f7f3c')
      hat.add(mesh(geometry(new SphereGeometry(0.43, 28, 14, 0, Math.PI * 2, 0, Math.PI / 2)), khaki, [0, 0, 0], [1, 0.8, 1]))
      const bill = mesh(geometry(new CylinderGeometry(0.3, 0.3, 0.03, 24, 1, false, -Math.PI / 2, Math.PI)), khaki, [0, 0.02, 0.3])
      bill.rotation.x = 0.12
      hat.add(bill)
      hat.add(mesh(geometry(new SphereGeometry(0.055, 12, 10)), toon('#ffd44d'), [0, 0.2, 0.38], [1, 1, 0.4]))
    } else if (key === 'guardian_crown') {
      hat.position.set(0, 0.33, -0.02)
      const gold = toon('#e3b02c')
      const ring = mesh(geometry(new TorusGeometry(0.3, 0.04, 8, 32)), gold)
      ring.rotation.x = Math.PI / 2
      hat.add(ring)
      const spike = geometry(new ConeGeometry(0.06, 0.2, 10))
      const leafy = toon('#56b870')
      for (let index = 0; index < 7; index += 1) {
        const angle = (index / 7) * Math.PI * 2
        hat.add(mesh(spike, index % 2 === 0 ? leafy : gold, [Math.sin(angle) * 0.3, 0.1, Math.cos(angle) * 0.3]))
      }
    } else if (key === 'legend_halo') {
      const halo = mesh(geometry(new TorusGeometry(0.3, 0.035, 10, 40)), new MeshBasicMaterial({ color: '#ffd44d' }), [0, 0.56, 0])
      petDisposables.push(halo.material)
      halo.rotation.x = Math.PI / 2 - 0.25
      hat.add(halo)
      extras.halo = halo
    }
  }

  function addNeckwear(key, root, neckY, proportions, extras) {
    if (!key) return
    const anchor = new Group()
    anchor.position.set(0, neckY - 0.02, 0.48 * proportions.body)
    // Collars sit lower at the throat than at the nape.
    anchor.rotation.x = 0.6
    anchor.scale.setScalar(proportions.body)
    root.add(anchor)
    const collar = (color, thickness = 0.05) => {
      const ring = mesh(geometry(new TorusGeometry(0.3, thickness, 10, 32)), toon(color))
      ring.rotation.x = Math.PI / 2
      anchor.add(ring)
    }

    if (key === 'green_bandana') {
      collar('#2f9e5f', 0.045)
      const cloth = mesh(geometry(new ConeGeometry(0.24, 0.34, 3)), toon('#36b06b'), [0, -0.07, 0.29], [1, 1, 0.3])
      cloth.rotation.set(Math.PI - 0.45, 0, 0)
      anchor.add(cloth)
    } else if (key === 'bell_collar') {
      collar('#d64545')
      anchor.add(mesh(geometry(new SphereGeometry(0.075, 16, 12)), toon('#f2c230'), [0, -0.09, 0.31]))
    } else if (key === 'knit_scarf') {
      collar('#2fa7a0', 0.085)
      const end = mesh(geometry(new CapsuleGeometry(0.06, 0.26, 4, 8)), toon('#f0ead8'), [0.16, -0.2, 0.26], [1, 1, 0.5])
      end.rotation.z = 0.25
      anchor.add(end)
    } else if (key === 'bow_tie') {
      const bamboo = toon('#7fb069')
      const wing = geometry(new ConeGeometry(0.1, 0.2, 4))
      const left = mesh(wing, bamboo, [-0.11, 0, 0.3])
      left.rotation.z = -Math.PI / 2
      const right = mesh(wing, bamboo, [0.11, 0, 0.3])
      right.rotation.z = Math.PI / 2
      anchor.add(left, right, mesh(geometry(new SphereGeometry(0.05, 12, 10)), toon('#c9a66b'), [0, 0, 0.31]))
    } else if (key === 'hero_cape') {
      collar('#f2c230', 0.04)
      // Draped over the back like a cloak: the top of a shell a little
      // larger than the body, hinged at the shoulders so it can flutter.
      const cape = new Group()
      const bodyY = neckY - 0.42 * proportions.body
      cape.position.set(0, bodyY + 0.3 * proportions.body, 0.25 * proportions.body)
      const shell = mesh(
        geometry(new SphereGeometry(1, 28, 14, 0, Math.PI * 2, 0, 1.05)),
        toon('#d33c32', { side: DoubleSide }),
        [0, -0.3 * proportions.body, -0.27 * proportions.body],
        [0.62 * proportions.body, 0.56 * proportions.body, 0.78 * proportions.body],
      )
      cape.add(shell)
      root.add(cape)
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
  const particles = []
  let dirty = true

  function spawn(kind, count, origin = [0, 1.5, 0.4]) {
    for (let index = 0; index < count; index += 1) {
      const sprite = new Sprite(new SpriteMaterial({ map: textures[kind], transparent: true, depthWrite: false }))
      const size = kind === 'heart' ? 0.22 : 0.18
      sprite.scale.setScalar(size)
      sprite.position.set(origin[0] + (Math.random() - 0.5) * 0.6, origin[1] + Math.random() * 0.3, origin[2] + (Math.random() - 0.5) * 0.3)
      scene.add(sprite)
      particles.push({
        sprite,
        size,
        life: 0,
        ttl: 1 + Math.random() * 0.6,
        velocity: new Vector3((Math.random() - 0.5) * 0.6, 0.7 + Math.random() * 0.6, (Math.random() - 0.5) * 0.3),
      })
    }
  }

  // Food appears in front of the pet while it eats.
  let food = null
  function showFood(kind) {
    removeFood()
    food = new Group()
    food.position.set(0, 0, 0.95)
    const bowlMaterial = new MeshToonMaterial({ color: '#4b8fd6', gradientMap: ramp })
    const bowlGeometry = new CylinderGeometry(0.24, 0.17, 0.12, 24)
    const berryGeometry = new SphereGeometry(0.06, 10, 8)
    const foodMaterials = ['#b03a6f', '#e2463a', '#7cc66f', '#ffb238'].map((color) => new MeshToonMaterial({ color, gradientMap: ramp }))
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
    if (kind === 'boop' || kind === 'play') spawn('heart', kind === 'play' ? 5 : 2)
    if (kind === 'evolve') spawn('sparkle', 16, [0, 1.0, 0.2])
    if (kind === 'cheer' || kind === 'outfit') spawn('sparkle', 7)
  }

  function animate(now) {
    if (!parts) return
    const { root, body, headPivot, eyes, ears, tail, tongue, extras, isCat, proportions } = parts
    const mood = appearance.mood
    const motion = reducedMotion ? 0 : 1
    const energy = mood === 'happy' ? 1.4 : mood === 'hungry' || mood === 'sad' ? 0.45 : 1

    // Idle: breathing, tail, ears, and a glance towards the pointer.
    body.scale.y = proportions.body * (1 + Math.sin(now * 2.2) * 0.025 * motion)
    const wagSpeed = isCat ? 1.6 : 9 * energy
    const wagSize = isCat ? 0.22 : 0.55 * energy
    tail.rotation.z = Math.sin(now * wagSpeed) * wagSize * motion
    tail.rotation.x = mood === 'sad' || mood === 'hungry' ? 0.6 : 0
    look.lerp(pointer, reducedMotion ? 1 : 0.08)
    const droop = mood === 'hungry' || mood === 'sad' ? 0.18 : 0
    headPivot.rotation.y = look.x * 0.55 * motion
    headPivot.rotation.x = -look.y * 0.25 * motion + droop
    headPivot.rotation.z = Math.sin(now * 0.9) * 0.05 * motion
    for (const ear of ears) {
      const twitch = Math.sin(now * 3 + ear.side) * 0.04 * motion
      // Floppy ears hang straighter, cat ears flatten back.
      ear.group.rotation.z = ear.rest - (isCat ? 0 : ear.side * droop * 1.2) + twitch
      ear.group.rotation.x = isCat ? -droop * 2 : 0
    }
    tongue.visible = mood === 'happy' && !isCat

    // Blink every few seconds; sad pets keep their eyes half closed.
    let lid = mood === 'sad' ? 0.55 : 1
    if (now > blinkAt) {
      const t = (now - blinkAt) / 0.16
      if (t >= 1) blinkAt = now + 2.5 + Math.random() * 3
      else lid *= 1 - Math.sin(Math.PI * t) * 0.92
    }
    eyes.scale.y = lid

    let lift = 0
    let spin = 0
    let squash = 1
    let nod = 0

    // Happy pets hop on their own now and then.
    if (motion && mood === 'happy' && !reaction && now > nextHop) {
      const t = (now - nextHop) / 0.5
      if (t >= 1) nextHop = now + 5 + Math.random() * 5
      else lift = hop(t) * 0.18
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
    root.scale.y = proportions.scale * squash
    headPivot.rotation.x += nod
    shadow.scale.setScalar(proportions.scale * (1 - lift * 0.35))

    if (extras.halo) {
      extras.halo.position.y = 0.56 + Math.sin(now * 2) * 0.03 * motion
      extras.halo.rotation.z = now * 0.8 * motion
    }
    if (extras.cape) extras.cape.rotation.x = Math.sin(now * 2.4) * 0.05 * motion
    if (aura.visible) aura.material.opacity = 0.75 + Math.sin(now * 1.5) * 0.15 * motion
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
  // can also be dragged around and booped.
  const raycaster = new Raycaster()
  let drag = null
  const onWindowPointer = (event) => {
    const rect = canvas.getBoundingClientRect()
    const x = (event.clientX - (rect.left + rect.width / 2)) / Math.max(window.innerWidth / 2, 1)
    const y = (event.clientY - (rect.top + rect.height / 2)) / Math.max(window.innerHeight / 2, 1)
    pointer.set(MathUtils.clamp(x, -1, 1), MathUtils.clamp(y, -1, 1))
    if (drag) {
      holder.rotation.y = drag.rotation + (event.clientX - drag.x) * 0.012
      drag.moved = drag.moved || Math.abs(event.clientX - drag.x) > 6
      dirty = true
    }
  }
  const onPointerDown = (event) => {
    if (!interactive) return
    drag = { x: event.clientX, rotation: holder.rotation.y, moved: false }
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
    animate(now)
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
        aura.scale.setScalar(appearance.stage >= 5 ? 3.4 : 2.6)
        // Without the island the camera follows the pet's size, so a baby
        // fills a small companion frame as well as a legend does.
        if (!scenery) {
          const size = (STAGES[appearance.stage] ?? STAGES[1]).scale
          target.set(0, 1.15 * size, 0)
          camera.position.set(0, 1.65 * size, 5.6 * size)
          camera.lookAt(target)
        }
      }
      dirty = true
    },
    react,
    resize,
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
      ramp.dispose()
      renderer.dispose()
      renderer.forceContextLoss()
    },
  }
}
