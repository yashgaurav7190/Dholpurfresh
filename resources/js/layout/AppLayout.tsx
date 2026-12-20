import Preloader from "@/skote/Preloader";
import SkoteShell from "@/skote/SkoteShell";
import { adminMenu } from "@/skote/menus";
import { useEffect, useState } from "react";
import api from "@/lib/api";


const AppLayout: React.FC = () => {
  const [isAdminAuthenticated, setIsAdminAuthenticated] = useState<
    boolean | null
  >(null);

  

  useEffect(() => {
    const checkAuth = async () => {
      try {
        const token = localStorage.getItem("admin-token");
        if (!token) {
          setIsAdminAuthenticated(false);
          if (window.location.pathname.startsWith("/admin")) {
            window.location.href = "/admin/signin";
          }
          return;
        }

        const res = await api.post(
          `/api/auth`,
          {},
          {
            
          }
        );

        if (res.status === 200) {
          setIsAdminAuthenticated(true);
          // redirect only if logged in but not already on an admin page
          if (window.location.pathname === "/admin/signin") {
            window.location.href = "/admin";
          }
        } else {
          setIsAdminAuthenticated(false);
          window.location.href = "/admin/signin";
        }
      } catch (err) {
        console.error("Auth check failed:", err);
        setIsAdminAuthenticated(false);
        window.location.href = "/admin/signin";
      }
    };

    checkAuth();
  }, []);

  if (isAdminAuthenticated === null || !isAdminAuthenticated) {
    return (
      <Preloader />
    );
  }

  return (
    <SkoteShell area="admin" menu={adminMenu} />
  );
};

export default AppLayout;
