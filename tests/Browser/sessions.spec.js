import {test, expect} from '@playwright/test'

test('separate local hosts keep both users signed in independently', async ({context,baseURL})=>{
  const port=new URL(baseURL).port
  const admin=await context.newPage(), customer=await context.newPage()
  async function login(page,host,email,password){
    await page.goto('http://'+host+'.localhost:'+port+'/login')
    await page.getByLabel('Email',{exact:true}).fill(email)
    await page.getByLabel('Password',{exact:true}).fill(password)
    await page.getByRole('button',{name:'Sign in'}).click()
    await expect(page).toHaveURL(/profile$/)
  }
  await login(admin,'admin','admin@example.test','OnlyForBrowserTests!')
  await login(customer,'customer','combined@example.test','password')
  await admin.goto('http://admin.localhost:'+port+'/admin')
  await expect(admin.getByRole('navigation',{name:'Studio'})).toBeVisible()
  await customer.reload()
  await expect(customer.getByRole('navigation',{name:'Studio'})).toHaveCount(0)
  await customer.getByRole('button',{name:'Sign out'}).click()
  await expect(customer).toHaveURL('http://customer.localhost:'+port+'/')
  await admin.reload()
  await expect(admin.getByRole('navigation',{name:'Studio'})).toBeVisible()
})
