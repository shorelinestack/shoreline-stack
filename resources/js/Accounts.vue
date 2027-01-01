<script setup>
import CompanyFields from './CompanyFields.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { CheckCircle2, Mail, LockKeyhole } from 'lucide-vue-next'
import logo from './mark.svg?raw'
import OrganizationForm from './OrganizationForm.vue'

const props = defineProps(['setup', 'section', 'emailAvailable', 'profile', 'status', 'email', 'token','organization'])
const titles = {profile: 'Your account', forgot: 'Forgot your password?', reset: props.setup ? 'Set up your account' : 'Reset your password', changed: 'Password updated'}
const details = useForm({
  name: props.profile?.name, email: props.profile?.email,
  company: props.profile?.company ?? '', company_website: props.profile?.company_website ?? '',
  phone: props.profile?.phone, current_password: ''
})
const recovery = useForm({...(props.setup?{setup:true,company:'',company_website:'',phone:''}:{}),email: props.email || '', token: props.token, password: '', password_confirmation: ''})
const change = useForm({current_password: '', password: '', password_confirmation: ''})
const verification = useForm({})

function submitRecovery() {
  if (props.section === 'forgot') recovery.post('/forgot-password')
  else recovery.post('/reset-password', {onFinish: () => recovery.reset('password', 'password_confirmation')})
}
</script>

<template>
<Head :title="titles[section] + ' | Shoreline Stack'">
  <meta name="referrer" content="no-referrer" />
</Head>
<header v-if="!profile"><div class="wrap flex items-center justify-between">
  <Link class="brand" href="/"><span v-html="logo"></span>Shoreline<span>Stack</span></Link>
  <Link href="/login">Sign in</Link>
</div></header>
<main class="wrap block bio">
  <span class="eyebrow"><LockKeyhole :size="16"/> Account settings</span>
  <h2>{{ titles[section] }}</h2>
  <p v-if="status" role="status" class="flex gap-2 items-center"><CheckCircle2 :size="20" class="shrink-0"/>{{ status }}</p>
  <template v-if="profile">
    <Link v-if="$page.props.studio" href="/requests">My requests</Link>
    <div class="flex gap-3 items-center flex-wrap mb-5">
      <span v-if="profile.email_verified_at" class="flex gap-2 items-center"><CheckCircle2 :size="18"/> Email verified</span>
      <template v-else>
        <span class="flex gap-2 items-center"><Mail :size="18"/> Email awaiting verification</span>
        <small v-if="emailAvailable === false">Email verification is temporarily unavailable.</small>
        <button v-else :disabled="verification.processing" @click="verification.post('/email/verification-notification')">{{verification.processing ? 'Sending…' : 'Resend link'}}</button>
      </template>
    </div>
    <OrganizationForm v-if="!$page.props.studio && organization" :key="organization?.id??0" :organization="organization" :company="profile.company"/>
    <form @submit.prevent="details.patch('/profile', { onFinish: () => { details.current_password='' } })">
      <label>Name<input v-model="details.name" required autocomplete="name" maxlength="100"></label>
      <label>Email<input type="email" v-model="details.email" required autocomplete="email" maxlength="254"></label>
      <label v-if="details.email !== profile.email">Current password to change email
        <input type="password" v-model="details.current_password" required autocomplete="current-password">
      </label>
      <div class="grid sm:grid-cols-2 gap-4">
        <CompanyFields v-if="!organization && !$page.props.studio" :form="details"/>
        <label>Phone (optional)<input type="tel" v-model="details.phone" maxlength="40" autocomplete="tel"></label>
      </div>
      <div role="alert" v-for="(error, field) in details.errors" :key="field">{{ error }}</div>
      <button class="btn" :disabled="details.processing">Save profile</button>
    </form>
    <details class="mt-5">
      <summary>Change password</summary>
      <form class="mt-4" @submit.prevent="change.put('/profile/password', { onFinish: () => { change.current_password=change.password=change.password_confirmation='' } })">
        <label>Current password<input type="password" v-model="change.current_password" required autocomplete="current-password"></label>
        <label>New password (12–72 characters)<input type="password" v-model="change.password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
        <label>Confirm new password<input type="password" v-model="change.password_confirmation" required autocomplete="new-password"></label>
        <div role="alert" v-for="(error, field) in change.errors" :key="field">{{ error }}</div>
        <button class="btn" :disabled="change.processing">Update password</button>
      </form>
    </details>
  </template>
  <template v-else-if="section === 'changed'">
    <p>You can now sign in with your new password.</p>
    <Link class="btn" href="/login">Sign in</Link>
  </template>
  <template v-else>
    <p v-if="section === 'forgot'">Enter the email you used to create your account. Each reset link works once and expires in an hour.</p>
    <form @submit.prevent="submitRecovery">
      <label>Email<input type="email" v-model="recovery.email" required autocomplete="email" maxlength="254"></label>
      <template v-if="section === 'reset'">
        <template v-if="setup">
          <small>Add any missing details now, or update them later in your profile.</small>
          <CompanyFields :form="recovery"/>
          <label>Phone (optional)<input type="tel" v-model.trim="recovery.phone" maxlength="40" autocomplete="tel"></label>
        </template>
        <label>New password (12–72 characters)<input type="password" v-model="recovery.password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
        <label>Confirm new password<input type="password" v-model="recovery.password_confirmation" required autocomplete="new-password"></label>
      </template>
      <div role="alert" v-for="(error, field) in recovery.errors" :key="field">{{ error }}</div>
      <button class="btn" :disabled="recovery.processing">{{ section === 'forgot' ? 'Email me a reset link' : setup ? 'Set password' : 'Reset password' }}</button>
    </form>
    <Link v-if="section === 'reset'" class="inline-block mt-4" href="/forgot-password">Request a new link</Link>
  </template>
</main>
</template>
