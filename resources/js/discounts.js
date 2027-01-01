export function preset(d,scope='document') {
  return {scope,discount_id:d?.id ?? null,description:d?.description ?? '',type:d?.type ?? 'percent',value:d?.value ?? ''}
}

export function copyDiscounts(line,fromEstimate=false) {
  return {discounts:(line.discounts ?? []).map(({amount_cents,...d})=>({
    ...d,scope:fromEstimate && d.scope==='document' ? 'estimate' : d.scope
  }))}
}

export function pricing(lines,value) {
  const balances = lines.map(l=>l.warranty ? 0 : value(l))
  const rows = []
  for (const scope of ['item','estimate','document']) {
    const base = [...balances]
    lines.forEach((line,i)=>{
      for (const d of line.discounts ?? []) {
        if(d.scope!==scope) continue
        const indices = lines.map((_,j)=>j).filter(j=>scope==='item' ? i===j :
          scope==='estimate' ? lines[j].estimate_id===line.estimate_id : true)
        const eligible = indices.reduce((sum,j)=>sum+base[j],0)
        const units = Math.round(Number(d.value)*100)
        const amount = !Number.isSafeInteger(units) || units<=0 ? 0 : d.type==='fixed' ? units :
          units>10000 ? 0 : Number((BigInt(eligible)*BigInt(units)+5000n)/10000n)
        let left=amount
        for(const j of indices) {
          const take=Math.min(balances[j],left)
          balances[j]-=take
          left-=take
        }
        rows.push({d,index:i,amount,invalid:!!left || !amount})
      }
    })
  }
  return {rows,net:rows.some(r=>r.invalid) ? null : balances.reduce((a,b)=>a+b,0)}
}
