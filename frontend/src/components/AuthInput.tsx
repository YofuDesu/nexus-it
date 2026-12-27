import { useState, type ComponentPropsWithoutRef } from 'react'

type Props = ComponentPropsWithoutRef<'input'> & { id: string }

export default function AuthInput({ id, type, className, ...props }: Props) {
  const [visible, setVisible] = useState(false)
  if (type !== 'password') {
    return <input {...props} id={id} type={type} className={className} />
  }

  const action = visible ? 'Hide' : 'Show'
  const field = id === 'password_confirmation' ? 'password confirmation' : 'password'

  return (
    <div className="relative">
      <input
        {...props}
        id={id}
        type={visible ? 'text' : 'password'}
        autoCapitalize="none"
        spellCheck={false}
        className={className + ' pr-20'}
      />
      <button
        type="button"
        aria-controls={id}
        aria-label={action + ' ' + field}
        disabled={props.disabled}
        onClick={() => setVisible((current) => !current)}
        className="absolute inset-y-1 right-1 rounded-md px-3 text-sm font-semibold text-blue-300 hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-blue-400"
      >
        {action}
      </button>
    </div>
  )
}
