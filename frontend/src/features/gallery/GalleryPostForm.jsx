import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { ArrowLeft, Camera, Send, Sparkles, Trophy } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { FileDropzone } from '../../components/ui/FileDropzone'
import { FormError, Notice } from '../../components/ui/feedback'
import { SelectField, TextareaField, TextField } from '../../components/ui/inputs'
import { PageHeader } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useCelebration } from '../../hooks/useCelebration'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { api, toFormData } from '../../lib/api'
import { isVideoFile, videoPoster } from '../../lib/media'
import { barangaysQuery } from '../../lib/queries'

const KINDS = [
  { value: 'clean_up', label: 'I helped clean a place', icon: Sparkles },
  { value: 'contest_entry', label: 'Enter a photo contest', icon: Trophy },
]

/** The first validation message for a field or any of its files. */
function fileError(error, name) {
  if (!error?.errors) return undefined
  const key = Object.keys(error.errors).find((field) => field === name || field.startsWith(`${name}.`))
  return key ? error.errors[key][0] : undefined
}

/**
 * Share photos or a video of a place someone cleaned, or a photo contest
 * entry. Residents post for themselves, barangay officials for their
 * barangay, MENRO personnel for their office (`staffMunicipality`).
 */
export function GalleryPostForm({ staffMunicipality = null, doneTo }) {
  const { user } = useAuth()
  const { features } = useSettings()
  const { celebrate } = useCelebration()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [params] = useSearchParams()
  const staff = Boolean(staffMunicipality)

  const represented = user?.represented_barangays ?? []
  const authorOptions = staff
    ? [{ value: 'menro', label: `MENRO ${staffMunicipality.name}` }]
    : [
        ...(user?.municipality ? [{ value: 'resident', label: `Myself (${user.name})` }] : []),
        ...represented.map((barangay) => ({ value: `barangay:${barangay.id}`, label: `Barangay ${barangay.name}` })),
      ]

  const [values, setValues] = useState(() => ({
    kind: !staff && params.get('kind') === 'contest_entry' ? 'contest_entry' : 'clean_up',
    author: authorOptions[0]?.value ?? 'resident',
    challenge_id: params.get('contest') ?? '',
    barangay_id: staff ? '' : String(user?.barangay?.id ?? ''),
    title: '',
    caption: '',
    location_name: '',
  }))
  const [before, setBefore] = useState([])
  const [media, setMedia] = useState([])
  const set = (field) => (event) => setValues((current) => ({ ...current, [field]: event.target.value }))

  const [authorType, representedId] = values.author.split(':')
  const municipalityId = staff
    ? staffMunicipality.id
    : authorType === 'barangay'
      ? represented.find((barangay) => String(barangay.id) === representedId)?.municipality_id
      : user?.municipality?.id
  const barangays = useQuery(barangaysQuery(municipalityId))
  const contest = values.kind === 'contest_entry'

  const contests = useQuery({
    queryKey: ['challenges', { filter: 'active', type: 'photo_contest', per_page: 20 }],
    queryFn: () => api.get('/challenges', { filter: 'active', type: 'photo_contest', per_page: 20 }).then((response) => response.data),
    enabled: contest && features.challenges,
  })
  const selectedContest = contests.data?.find((item) => String(item.id) === String(values.challenge_id))
  const wrongEntrant =
    selectedContest &&
    ((selectedContest.entrant_type?.value === 'barangay' && authorType !== 'barangay') || (selectedContest.entrant_type?.value !== 'barangay' && authorType === 'barangay'))

  const submit = useMutation({
    mutationFn: async () => {
      const video = media.find(isVideoFile)
      const poster = video ? await videoPoster(video) : null

      return api.post(
        '/gallery',
        toFormData({
          kind: values.kind,
          author_type: authorType,
          municipality_id: staff ? staffMunicipality.id : undefined,
          barangay_id: authorType === 'barangay' ? representedId : values.barangay_id || undefined,
          challenge_id: contest ? values.challenge_id || undefined : undefined,
          title: values.title,
          caption: values.caption || undefined,
          location_name: values.location_name || undefined,
          media,
          before_photo: !contest ? before[0] : undefined,
          video_poster: poster ?? undefined,
        }),
      )
    },
    onSuccess: (response) => {
      const post = response.data
      queryClient.invalidateQueries({ queryKey: ['gallery'] })
      queryClient.invalidateQueries({ queryKey: ['challenges'] })
      const published = post.status.value === 'approved'

      celebrate({
        tone: contest ? 'trophy' : 'success',
        icon: contest ? Trophy : Camera,
        eyebrow: contest ? 'Entry received' : published ? 'Published' : 'Shared',
        title: published ? 'It is in the gallery' : contest ? 'Good luck!' : 'Thank you for caring for your community!',
        message: published
          ? 'Residents can see and cheer it now.'
          : contest
            ? 'MENRO reviews every entry. Approved entries appear in the contest gallery, and the winners are announced when the contest ends.'
            : 'MENRO will review your post. Once it is approved it appears in the gallery and earns you EcoPoints.',
      })
      navigate(doneTo ? doneTo(post) : `/app/gallery/${post.id}`, { replace: true })
    },
  })

  const fieldError = (name) => submit.error?.field?.(name)

  if (!authorOptions.length) {
    return <Notice tone="attention" title="Set your municipality first">Choose your municipality in your profile to post to its gallery.</Notice>
  }

  return (
    <form
      noValidate
      onSubmit={(event) => {
        event.preventDefault()
        submit.mutate()
      }}
      className="space-y-5"
    >
      <FormError error={submit.error?.status === 403 ? submit.error : submit.error && !Object.keys(submit.error.errors ?? {}).length ? submit.error : null} />

      {!staff && (
        <fieldset>
          <legend className="sr-only">What are you sharing?</legend>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            {KINDS.map((kind) => {
              const selected = values.kind === kind.value
              return (
                <label
                  key={kind.value}
                  className={clsx(
                    'flex min-h-16 cursor-pointer items-center gap-3 rounded-2xl border p-4 text-sm font-semibold transition-colors has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-brand-100',
                    selected ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-line-strong bg-surface text-ink-soft hover:border-brand-200',
                  )}
                >
                  <input type="radio" name="kind" value={kind.value} checked={selected} onChange={set('kind')} className="sr-only" />
                  <span className={clsx('inline-flex size-10 items-center justify-center rounded-xl', selected ? 'bg-primary text-on-primary' : 'bg-canvas text-muted')}>
                    <kind.icon aria-hidden="true" className="size-5" />
                  </span>
                  {kind.label}
                </label>
              )
            })}
          </div>
        </fieldset>
      )}

      <Card>
        <div className="space-y-4">
          {contest && (
            <>
              <SelectField
                label="Photo contest"
                required
                placeholder={contests.isLoading ? 'Loading contests…' : contests.data?.length ? 'Choose a contest' : 'No contest is open right now'}
                value={values.challenge_id}
                onChange={set('challenge_id')}
                options={(contests.data ?? []).map((item) => ({ value: String(item.id), label: item.title }))}
                error={fieldError('challenge_id')}
              />
              {wrongEntrant && (
                <Notice tone="attention">
                  {selectedContest.entrant_type.value === 'barangay'
                    ? 'Barangays enter this contest. Only a barangay account can submit the entry.'
                    : 'Residents enter this contest in their own name. Post as yourself.'}
                </Notice>
              )}
            </>
          )}

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {authorOptions.length > 1 && (
              <SelectField label="Post as" value={values.author} onChange={set('author')} options={authorOptions} error={fieldError('author_type')} />
            )}
            {authorType !== 'barangay' && (
              <SelectField
                label="Barangay"
                placeholder="Select barangay (optional)"
                value={values.barangay_id}
                onChange={set('barangay_id')}
                options={(barangays.data ?? []).map((item) => ({ value: String(item.id), label: item.name }))}
                error={fieldError('barangay_id')}
              />
            )}
          </div>

          <TextField
            label="Title"
            required
            maxLength={120}
            value={values.title}
            onChange={set('title')}
            placeholder={contest ? 'e.g. Rizal Street after the morning sweep' : 'e.g. Cleared the creek behind the chapel'}
            error={fieldError('title')}
          />
          <TextareaField
            label="Story"
            rows={3}
            maxLength={1000}
            value={values.caption}
            onChange={set('caption')}
            placeholder={contest ? 'What makes this place clean?' : 'What did you clean, who helped, and how much did you collect?'}
            hint="Avoid sharing other people's personal details. Ask before photographing anyone."
            error={fieldError('caption')}
          />
          <TextField label="Place" maxLength={160} value={values.location_name} onChange={set('location_name')} placeholder="e.g. Shoreline near the chapel" error={fieldError('location_name')} />
        </div>
      </Card>

      <Card>
        <div className="space-y-5">
          {!contest && (
            <FileDropzone
              files={before}
              onChange={setBefore}
              max={1}
              label="Before photo (optional)"
              hint="How the place looked before. With an after photo, people can compare them with a slider."
              error={fileError(submit.error, 'before_photo')}
            />
          )}
          <FileDropzone
            files={media}
            onChange={setMedia}
            max={4}
            required
            allowVideo={!contest}
            label={contest ? 'Your photo' : 'After photos or a short video'}
            error={fileError(submit.error, 'media') ?? fileError(submit.error, 'video_poster')}
          />
        </div>
      </Card>

      <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p className="text-sm text-brand-700">
          {staff ? 'MENRO posts are published right away and earn no EcoPoints.' : contest ? 'Winners are chosen by MENRO when the contest ends.' : 'Approved clean-ups earn EcoPoints.'}
        </p>
        <Button type="submit" size="lg" loading={submit.isPending} disabled={user?.email_verified === false || Boolean(wrongEntrant)} iconRight={Send} className="w-full sm:w-auto">
          {staff ? 'Publish' : contest ? 'Submit entry' : 'Share clean-up'}
        </Button>
      </div>
    </form>
  )
}

/** /app/gallery/new for residents and barangay officials. */
export function GalleryPostFormPage() {
  useDocumentTitle('Share in the gallery')
  const { user } = useAuth()

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <Link to="/app/gallery" className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Gallery
      </Link>
      <PageHeader title="Share in the gallery" subtitle="Show the places you helped clean, or enter a photo contest." />
      {user?.email_verified === false && (
        <Notice tone="info" title="Verify your email to post">
          Confirm your email address with the link we sent you. The banner above can send a new link.
        </Notice>
      )}
      <GalleryPostForm />
    </div>
  )
}

/** /menro/gallery/new: an update from the MENRO office, published directly. */
export function MenroGalleryPostPage({ basePath }) {
  useDocumentTitle('Post a MENRO update')
  const { municipality } = useStaffMunicipality()

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <Link to={basePath} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Gallery review
      </Link>
      <PageHeader title="Post a MENRO update" subtitle={`Show residents of ${municipality?.name ?? 'the municipality'} the places your team cleaned.`} />
      {municipality && <GalleryPostForm key={municipality.id} staffMunicipality={municipality} doneTo={() => `${basePath}?status=approved`} />}
    </div>
  )
}
