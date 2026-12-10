import {lazy,Suspense,useEffect,useState} from 'react';
import {createRoot} from 'react-dom/client';
import {Board,Schedule,Practice,Progress} from './child';
const Manage = lazy(() => import('./manage').then(module => ({default:module.Manage})));
const Admin = lazy(() => import('./manage').then(module => ({default:module.Admin})));
import './style.css';

let token = document.querySelector('meta[name="csrf-token"]').content;
export async function api(path, method = 'GET', body, retry = true) {
    const file = body instanceof FormData;
    const res = await fetch('/api/'+path, {method, headers:{
        Accept:'application/json','X-CSRF-TOKEN':token, ...(body && !file ? {'Content-Type':'application/json'} : {})
    }, body:file ? body : body && JSON.stringify(body)});
    if(res.status === 419 && retry && method !== 'GET') {
        await api('session');
        return api(path, method, body, false);
    }
    if(res.status === 204) return;
    const data = await res.json().catch(() => ({}));
    if(!res.ok) {
        const errors = {401:'Hãy đăng nhập.',403:'Bạn không có quyền thực hiện thao tác này.',404:'Không tìm thấy dữ liệu.',419:'Hãy tải lại trang để tiếp tục.',422:'Hãy kiểm tra các thông tin đã nhập.',429:'Hãy chờ một phút rồi thử lại.'};
        throw Object.assign(new Error(/[À-ỹ]/u.test(data.message || '') ? data.message : errors[res.status] || 'Không kết nối được. Hãy thử lại.'), {status:res.status});
    }
    if(data.token) token = data.token;
    return data;
}
export const fields = event => Object.fromEntries(new FormData(event.currentTarget));
export const roles = {child:'Trẻ',parent:'Phụ huynh',teacher:'Giáo viên',admin:'Quản trị viên'};
export function Metric({label,value}) { return <div className="metric"><strong>{value}</strong>{label}</div>; }
function Brand(){return <div className="brand"><span aria-hidden="true">✦</span><div>Tiếng nói của em<small>SpeakWithMe</small></div></div>;}

function App(){
    const [data,setData] = useState(null), [child,setChild] = useState(''), [page,setPage] = useState('board');
    const [ready,setReady] = useState(false), [busy,setBusy] = useState(false), [notice,setNotice] = useState({});
    const admin = location.pathname === '/admin';

    async function load(id = child, initial = false){
        let workspace = await api('workspace'+(id ? '?child='+id : ''));
        if(initial && workspace.children.length){
            id = String(workspace.children[0].id);
            workspace = await api('workspace?child='+id);
        }
        if(admin && workspace.user.role === 'admin') workspace.admin = await api('admin');
        setChild(id);
        setData(workspace);
    }
    useEffect(() => {
        load('',true).catch(error => {if(error.status !== 401) setNotice({error:true,text:error.message});}).finally(() => setReady(true));
    },[]);
    async function run(action,success){
        setBusy(true); setNotice({});
        try { await action(); if(success) setNotice({text:success}); }
        catch(error){setNotice({error:true,text:error.message}); if(error.status === 401) setData(null);}
        finally {setBusy(false);}
    }

    const feedback = <p className={'notice '+(notice.error ? 'error' : '')} role={notice.error ? 'alert' : 'status'}>{notice.text}</p>;
    if(!ready) return <main><p role="status">Đang tải…</p></main>;
    if(!data) return <main className="signin">
        <section className="intro"><Brand/><span className="art" aria-hidden="true">💬</span><h1>Mỗi hình là một lời em muốn nói.</h1><p>Chọn thẻ, ghép câu và chia sẻ điều em cần.</p></section>
        <section className="panel login"><h2>{admin ? 'Đăng nhập quản trị' : 'Đăng nhập'}</h2>{feedback}
            <form onSubmit={event => {event.preventDefault();const input = fields(event);run(async () => {await api('login','POST',input);await load('',true);});}}>
                <label>Email<input name="email" type="email" autoComplete="username" required/></label>
                <label>Mật khẩu<input name="password" type="password" autoComplete="current-password" required/></label>
                <button className="primary" disabled={busy}>Đăng nhập</button>
            </form>{admin && <a href="/">Về trang giao tiếp</a>}
        </section>
    </main>;

    const role = data.user.role, caregiver = ['parent','teacher'].includes(role);
    const profile = data.children.find(item => String(item.id) === child);
    const tabs = [['board','💬 Giao tiếp'],['schedule','📅 Lịch của em'],['practice','🧩 Luyện tập'],...(caregiver ? [['manage','🗂 Quản lý'],['progress','📈 Tiến bộ']] : [])];
    const props = {data,child,profile,caregiver,run,load,busy};
    const Page = {board:Board,schedule:Schedule,practice:Practice,manage:Manage,progress:Progress}[page];

    return <><a className="skip" href="#main">Đến nội dung</a>
        <header><div className="top"><Brand/><div className="actions"><span>{data.user.name} · {roles[role]}</span>
            <button disabled={busy} onClick={() => run(async () => {await api('logout','POST');setData(null);setChild('');setPage('board');})}>Đăng xuất</button>
        </div></div></header>
        {!admin && <nav className="nav" aria-label="Chức năng">
            {tabs.map(([id,label]) => <button key={id} disabled={busy} aria-current={page === id ? 'page' : undefined} onClick={() => {setPage(id);setNotice({});}}>{label}</button>)}
            {!!data.children.length && <label className="profile">Hồ sơ<select value={child} disabled={busy} onChange={event => {const id = event.target.value;run(() => load(id));}}>{data.children.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>}
        </nav>}
        <main id="main" tabIndex="-1">{feedback}
            <Suspense fallback={<p role="status">Đang tải chức năng…</p>}>
                {admin ? (data.admin ? <Admin {...props}/> : <p>Bạn cần tài khoản quản trị. <a href="/">Về trang giao tiếp</a></p>)
                : child || ['board','manage'].includes(page) ? <Page key={child+page} {...props}/> : <p>Chọn hoặc tạo hồ sơ trẻ để tiếp tục.</p>}
            </Suspense>
        </main></>;
}
createRoot(document.querySelector('#app')).render(<App/>);

