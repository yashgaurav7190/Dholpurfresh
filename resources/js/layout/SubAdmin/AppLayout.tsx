import Preloader from "@/skote/Preloader";
import SkoteShell from "@/skote/SkoteShell";
import { subAdminMenu } from "@/skote/menus";
import api from "@/lib/api";
import axios from "axios";
import { useEffect, useState } from "react";


const SubAdminAppLayout: React.FC = () => {
  const [isSubAdminAuthenticated, setIsSubAdminAuthenticated] = useState<
    boolean | null
  >(null);

  useEffect(() => {
    const checkAuth = async () => {
      try {
        const token = localStorage.getItem("sub-admin-token");
        if (!token) {
          setIsSubAdminAuthenticated(false);
          if (window.location.pathname.startsWith("/sub-admin")) {
            window.location.href = "/sub-admin/signin";
          }
          return;
        }

        const res = await api.post(
          `/api/auth`,
          {},
          {
            
          }
        );

        console.log(res.status);

        if (res.status === 200) {
          setIsSubAdminAuthenticated(true);
          if (window.location.pathname === "/sub-admin/signin") {
            window.location.href = "/sub-admin";
          }
        } else  if (res.status === 423) {
          window.location.href = "/maintenance";
          return;
        }else {
          setIsSubAdminAuthenticated(false);
          window.location.href = "/sub-admin/signin";
        }
      } catch (err: any) {
        if (axios.isAxiosError(err) && err.response && err.response.status === 423) {
          // Redirect to maintenance page if backend reports maintenance mode
          window.location.href = "/maintenance";
          return;
        }
        setIsSubAdminAuthenticated(false);
        window.location.href = "/sub-admin/signin";
      }
    };

    checkAuth();
  }, []);

  if (isSubAdminAuthenticated === null || !isSubAdminAuthenticated) {
    return (
      <Preloader />
    );
  }

  return (
    <SkoteShell area="sub-admin" menu={subAdminMenu} />
  );
};

export default SubAdminAppLayout;
