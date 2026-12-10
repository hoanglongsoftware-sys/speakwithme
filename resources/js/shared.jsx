import {guestRequest} from './guest';

let token = document.querySelector('meta[name="csrf-token"]').content;
export async function api(path, method = 'GET', body, retry = true) {
    const local = await guestRequest(path,method,body,api);
    if(local.handled) return local.value;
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
export const roles = {child:'Trẻ',parent:'Phụ huynh',teacher:'Giáo viên',admin:'Quản trị viên',guest:'Dùng trên thiết bị'};
export function Metric({label,value}) { return <div className="metric"><strong>{value}</strong>{label}</div>; }
